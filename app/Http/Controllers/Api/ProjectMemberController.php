<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\AccessResolver;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Project-specific members (issue #6894): users who belong to one project
 * without belonging to the project's team. Management requires the write
 * level on the project plus team membership or the project admin role, so a
 * plain project member can never manage membership, and no endpoint here can
 * grant team-level access.
 */
class ProjectMemberController extends Controller
{
    private function projectFromRoute(Request $request): ?Project
    {
        $teamId = getTeamIdFromToken();
        if (is_null($teamId)) {
            return null;
        }

        return Project::whereTeamId($teamId)->whereUuid($request->route('uuid'))->first();
    }

    private function canManageMembers(Request $request, Project $project): bool
    {
        $user = $request->user();
        $resolver = app(AccessResolver::class);
        if (! $resolver->allows($user, AccessLevel::Write, $project)) {
            return false;
        }
        if ($user->teams()->where('teams.id', $project->team_id)->exists()) {
            return true;
        }
        $membership = $user->memberProjects()->where('projects.id', $project->id)->first();

        return $membership !== null && $membership->pivot->role === 'admin';
    }

    private function serializeMembers(Project $project)
    {
        return $project->members->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->pivot->role,
        ])->values();
    }

    #[OA\Get(
        summary: 'List project members',
        description: 'List the project-specific members of a project (users who are not members of the project team).',
        path: '/projects/{uuid}/members',
        operationId: 'list-project-members',
        security: [['bearerAuth' => []]],
        tags: ['Projects'],
        parameters: [
            new OA\Parameter(name: 'uuid', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'List of project-specific members.'),
            new OA\Response(response: 401, ref: '#/components/responses/401'),
            new OA\Response(response: 403, ref: '#/components/responses/403'),
            new OA\Response(response: 404, ref: '#/components/responses/404'),
        ]
    )]
    public function index(Request $request)
    {
        $project = $this->projectFromRoute($request);
        if (! $project) {
            return response()->json(['message' => 'Project not found.'], 404);
        }
        $this->authorize('view', $project);
        $project->load('members');

        return response()->json(serializeApiResponse($this->serializeMembers($project)));
    }

    #[OA\Post(
        summary: 'Add project member',
        description: 'Add an existing user as a project-specific member of a project, by user id or email. The user does not join the project team.',
        path: '/projects/{uuid}/members',
        operationId: 'add-project-member',
        security: [['bearerAuth' => []]],
        tags: ['Projects'],
        parameters: [
            new OA\Parameter(name: 'uuid', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'user_id', type: 'integer'),
                            new OA\Property(property: 'email', type: 'string'),
                            new OA\Property(property: 'role', type: 'string', enum: ['member', 'admin']),
                        ]
                    )
                ),
            ]
        ),
        responses: [
            new OA\Response(response: 201, description: 'Project member added.'),
            new OA\Response(response: 401, ref: '#/components/responses/401'),
            new OA\Response(response: 403, ref: '#/components/responses/403'),
            new OA\Response(response: 404, ref: '#/components/responses/404'),
            new OA\Response(response: 422, ref: '#/components/responses/422'),
        ]
    )]
    public function store(Request $request)
    {
        $project = $this->projectFromRoute($request);
        if (! $project) {
            return response()->json(['message' => 'Project not found.'], 404);
        }
        if (! $this->canManageMembers($request, $project)) {
            return response()->json(['message' => 'You are not authorized to manage members of this project.'], 403);
        }
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'required_without:email'],
            'email' => ['nullable', 'email', 'required_without:user_id'],
            'role' => ['nullable', 'string', 'in:member,admin'],
        ]);
        $user = isset($validated['user_id'])
            ? User::find($validated['user_id'])
            : User::whereEmail(strtolower($validated['email']))->first();
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        $project->members()->syncWithoutDetaching([
            $user->id => ['role' => $validated['role'] ?? 'member'],
        ]);
        $project->load('members');

        return response()->json(serializeApiResponse($this->serializeMembers($project)), 201);
    }

    #[OA\Patch(
        summary: 'Update project member',
        description: 'Change the role of a project-specific member.',
        path: '/projects/{uuid}/members/{user_id}',
        operationId: 'update-project-member',
        security: [['bearerAuth' => []]],
        tags: ['Projects'],
        parameters: [
            new OA\Parameter(name: 'uuid', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'application/json',
                    schema: new OA\Schema(
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'role', type: 'string', enum: ['member', 'admin']),
                        ]
                    )
                ),
            ]
        ),
        responses: [
            new OA\Response(response: 200, description: 'Project member updated.'),
            new OA\Response(response: 401, ref: '#/components/responses/401'),
            new OA\Response(response: 403, ref: '#/components/responses/403'),
            new OA\Response(response: 404, ref: '#/components/responses/404'),
            new OA\Response(response: 422, ref: '#/components/responses/422'),
        ]
    )]
    public function update(Request $request)
    {
        $project = $this->projectFromRoute($request);
        if (! $project) {
            return response()->json(['message' => 'Project not found.'], 404);
        }
        if (! $this->canManageMembers($request, $project)) {
            return response()->json(['message' => 'You are not authorized to manage members of this project.'], 403);
        }
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:member,admin'],
        ]);
        $userId = (int) $request->route('user_id');
        if (! $project->members()->where('users.id', $userId)->exists()) {
            return response()->json(['message' => 'Project member not found.'], 404);
        }
        $project->members()->updateExistingPivot($userId, ['role' => $validated['role']]);
        $project->load('members');

        return response()->json(serializeApiResponse($this->serializeMembers($project)));
    }

    #[OA\Delete(
        summary: 'Remove project member',
        description: 'Remove a project-specific member from a project. Team membership is not affected.',
        path: '/projects/{uuid}/members/{user_id}',
        operationId: 'remove-project-member',
        security: [['bearerAuth' => []]],
        tags: ['Projects'],
        parameters: [
            new OA\Parameter(name: 'uuid', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Project member removed.'),
            new OA\Response(response: 401, ref: '#/components/responses/401'),
            new OA\Response(response: 403, ref: '#/components/responses/403'),
            new OA\Response(response: 404, ref: '#/components/responses/404'),
        ]
    )]
    public function destroy(Request $request)
    {
        $project = $this->projectFromRoute($request);
        if (! $project) {
            return response()->json(['message' => 'Project not found.'], 404);
        }
        if (! $this->canManageMembers($request, $project)) {
            return response()->json(['message' => 'You are not authorized to manage members of this project.'], 403);
        }
        $userId = (int) $request->route('user_id');
        if (! $project->members()->where('users.id', $userId)->exists()) {
            return response()->json(['message' => 'Project member not found.'], 404);
        }
        $project->members()->detach($userId);

        return response()->json(['message' => 'Project member removed.']);
    }
}
