<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\BuildsResponse;
use App\Mcp\Concerns\ResolvesTeam;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Project-specific members of one project (issue #6894): users who belong to
 * the project without belonging to its team.
 */
#[IsReadOnly]
class ListProjectMembers extends Tool
{
    protected string $name = 'list_project_members';

    protected string $description = 'List project-specific members of a project (users who are not members of the project team), by project UUID.';

    use BuildsResponse;
    use ResolvesTeam;

    public function handle(Request $request): Response
    {
        if ($error = $this->ensureAbility($request, 'read', $this->name)) {
            return $error;
        }

        $teamId = $this->resolveTeamId($request);
        if (is_null($teamId)) {
            return $this->mcpError($request, 'Invalid token.');
        }

        $projectUuid = $request->get('project_uuid');
        if (! is_string($projectUuid) || $projectUuid === '') {
            return $this->mcpError($request, 'project_uuid must be a non-empty string.');
        }

        $project = Project::query()->where('team_id', $teamId)->where('uuid', $projectUuid)->first();
        if (! $project) {
            return $this->mcpError($request, 'Project not found.');
        }

        $user = $request->user();
        if (! $user || ! $user->can('view', $project)) {
            return $this->mcpError($request, 'You are not authorized to view this project.');
        }

        $args = $this->paginationArgs($request);
        $members = $project->members()->orderBy('name')->get();
        $total = $members->count();

        // Users have no public UUID column; email is the stable public identifier.
        $page = $members
            ->slice($args['offset'], $args['per_page'])
            ->map(fn ($member) => $this->scrubSensitive([
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->pivot->role ?? null,
            ]))
            ->values()
            ->all();

        return $this->mcpSuccess($request, $this->respond(
            $page,
            [],
            $this->paginationMeta('list_project_members', $args, $total),
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_uuid' => $schema->string()->description('UUID of the project.')->required(),
            'page' => $schema->integer()->description('Page number (default 1).'),
            'per_page' => $schema->integer()->description('Items per page (default 50, max 100).'),
        ];
    }
}
