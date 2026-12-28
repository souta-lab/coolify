<section class="application-settings-section">
    <h3>Project members</h3>
    <p class="text-sm opacity-70">
        Project members can access this project only. They do not join the team and cannot reach
        servers, private keys, team settings, or other projects.
    </p>

    <div class="flex flex-col gap-2 py-4">
        @forelse ($members as $member)
            <div class="flex items-center justify-between gap-4">
                <div>
                    <span>{{ $member->name }}</span>
                    <span class="text-sm opacity-70">{{ $member->email }}</span>
                    <span class="text-sm opacity-70">({{ $member->pivot->role }})</span>
                </div>
                @can('update', $project)
                    <button class="button danger" wire:click="removeMember({{ $member->id }})">Remove</button>
                @endcan
            </div>
        @empty
            <p class="text-sm opacity-70">No project-specific members yet.</p>
        @endforelse

        @foreach ($invitations as $invitation)
            <div class="flex items-center justify-between gap-4">
                <div>
                    <span>{{ $invitation->email }}</span>
                    <span class="text-sm opacity-70">(invited, {{ $invitation->role }})</span>
                </div>
            </div>
        @endforeach
    </div>

    @can('update', $project)
        <form wire:submit="addMember" class="flex flex-wrap items-end gap-2">
            <div>
                <label for="project-member-email">Email</label>
                <input id="project-member-email" type="email" wire:model="email" required>
            </div>
            <div>
                <label for="project-member-role">Role</label>
                <select id="project-member-role" wire:model="role">
                    <option value="member">Member (read + deploy)</option>
                    <option value="admin">Admin (write + delete)</option>
                </select>
            </div>
            <button type="submit" class="button">Add to project</button>
        </form>
    @endcan
</section>
