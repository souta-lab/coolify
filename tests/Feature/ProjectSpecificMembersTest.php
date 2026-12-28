<?php

use App\Enums\AccessLevel;
use App\Models\Environment;
use App\Models\InstanceSettings;
use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Access\AccessResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.maintenance.driver' => 'file']);
    InstanceSettings::unguarded(fn () => InstanceSettings::firstOrCreate(['id' => 0], ['is_api_enabled' => true]));

    $this->team = Team::factory()->create();
    $this->owner = User::factory()->create();
    $this->team->members()->attach($this->owner->id, ['role' => 'owner']);
    session(['currentTeam' => $this->team]);

    $this->project = Project::factory()->create(['team_id' => $this->team->id]);
    $this->otherProject = Project::factory()->create(['team_id' => $this->team->id]);
    $this->environment = Environment::factory()->create(['project_id' => $this->project->id]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id]);

    $this->outsider = User::factory()->create();
});

function projectMemberToken(User $user, int $teamId, Project $project, array $abilities): string
{
    $newToken = $user->createToken('project-member-test', $abilities, null, $teamId);
    $newToken->accessToken->forceFill([
        'scopes' => [['scope' => 'project', 'uuid' => $project->uuid]],
    ])->save();

    return $newToken->plainTextToken;
}

test('team owner adds a project-specific member through the API without team membership', function () {
    $token = $this->owner->createToken('owner-test', ['root'], null, $this->team->id)->plainTextToken;

    $this->withToken($token)->postJson("/api/v1/projects/{$this->project->uuid}/members", [
        'user_id' => $this->outsider->id,
        'role' => 'member',
    ])->assertCreated();

    expect($this->project->members()->where('users.id', $this->outsider->id)->exists())->toBeTrue()
        ->and($this->outsider->teams()->where('teams.id', $this->team->id)->exists())->toBeFalse();
});

test('project member can open and deploy in their project but nothing else', function () {
    $this->project->members()->attach($this->outsider->id, ['role' => 'member']);
    $resolver = app(AccessResolver::class);

    expect($resolver->canOpen($this->outsider, $this->project))->toBeTrue()
        ->and($resolver->allows($this->outsider, AccessLevel::Deploy, $this->project))->toBeTrue()
        ->and($resolver->allows($this->outsider, AccessLevel::Write, $this->project))->toBeFalse()
        ->and($resolver->canOpen($this->outsider, $this->otherProject))->toBeFalse()
        ->and($resolver->allows($this->outsider, AccessLevel::Read, $this->otherProject))->toBeFalse()
        ->and($resolver->allowsTeamWide($this->outsider, AccessLevel::Read, $this->team->id))->toBeFalse()
        ->and($resolver->allowsOnServer($this->outsider, AccessLevel::Read, $this->server))->toBeFalse();
});

test('project member with a project-scoped token reads their project and not another one', function () {
    $this->project->members()->attach($this->outsider->id, ['role' => 'member']);
    $token = projectMemberToken($this->outsider, $this->team->id, $this->project, ['read', 'deploy']);

    $this->withToken($token)->getJson("/api/v1/projects/{$this->project->uuid}")->assertOk();
    $this->withToken($token)->getJson("/api/v1/projects/{$this->otherProject->uuid}")->assertNotFound();
});

test('project member cannot manage project members, project admin can', function () {
    $this->project->members()->attach($this->outsider->id, ['role' => 'member']);
    $memberToken = projectMemberToken($this->outsider, $this->team->id, $this->project, ['read', 'deploy', 'write']);

    $candidate = User::factory()->create();
    $this->withToken($memberToken)->postJson("/api/v1/projects/{$this->project->uuid}/members", [
        'user_id' => $candidate->id,
    ])->assertForbidden();

    $this->project->members()->updateExistingPivot($this->outsider->id, ['role' => 'admin']);
    $adminToken = projectMemberToken($this->outsider, $this->team->id, $this->project, ['write', 'delete']);
    $this->withToken($adminToken)->postJson("/api/v1/projects/{$this->project->uuid}/members", [
        'user_id' => $candidate->id,
    ])->assertCreated();
});

test('project invitation carries a project scope and no team membership attributes', function () {
    $invitation = TeamInvitation::create([
        'team_id' => $this->team->id,
        'project_id' => $this->project->id,
        'uuid' => str()->uuid(),
        'email' => 'invited@example.com',
        'role' => 'admin',
        'link' => 'https://example.com/invitation',
        'via' => 'link',
    ]);

    expect($invitation->isProjectInvitation())->toBeTrue()
        ->and($invitation->projectMembershipAttributes())->toBe(['role' => 'admin'])
        ->and($invitation->project->is($this->project))->toBeTrue();
});
