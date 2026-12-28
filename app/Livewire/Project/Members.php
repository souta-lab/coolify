<?php

namespace App\Livewire\Project;

use App\Models\Project;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Project-specific members (issue #6894): users who belong to this project
 * only, without joining the project's team. Managed from the project page;
 * the same users are listed read-only on the team members page.
 */
class Members extends Component
{
    use AuthorizesRequests;

    public Project $project;

    public string $email = '';

    public string $role = 'member';

    public function addMember(): void
    {
        try {
            $this->authorize('update', $this->project);
            $this->validate([
                'email' => ['required', 'email'],
                'role' => ['required', 'in:member,admin'],
            ]);

            $email = strtolower(trim($this->email));
            $user = User::whereEmail($email)->first();
            if ($user) {
                $this->project->members()->syncWithoutDetaching([
                    $user->id => ['role' => $this->role],
                ]);
                $this->dispatch('success', 'Project member added.');
            } else {
                $uuid = Str::uuid()->toString();
                TeamInvitation::firstOrCreate([
                    'team_id' => $this->project->team_id,
                    'project_id' => $this->project->id,
                    'email' => $email,
                ], [
                    'uuid' => $uuid,
                    'role' => $this->role,
                    'link' => route('team.invitation.show', ['uuid' => $uuid]),
                    'via' => 'link',
                ]);
                $this->dispatch('success', 'Project invitation created.');
            }
            $this->reset('email');
            $this->project->refresh();
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function removeMember(int $userId): void
    {
        try {
            $this->authorize('update', $this->project);
            $this->project->members()->detach($userId);
            $this->project->refresh();
            $this->dispatch('success', 'Project member removed.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render()
    {
        return view('livewire.project.members', [
            'members' => $this->project->members()->orderBy('name')->get(),
            'invitations' => TeamInvitation::where('project_id', $this->project->id)->get(),
        ]);
    }
}
