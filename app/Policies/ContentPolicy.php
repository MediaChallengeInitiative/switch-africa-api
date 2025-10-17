<?php

namespace App\Policies;

use App\Models\Content;
use App\Models\User;

class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Content $content): bool
    {
        return $content->status === 'published' || 
               $user->id === $content->user_id ||
               $user->communities()->where('id', $content->community_id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, Content $content): bool
    {
        return $user->id === $content->user_id;
    }

    public function delete(User $user, Content $content): bool
    {
        return $user->id === $content->user_id;
    }

    public function publish(User $user, Content $content): bool
    {
        return $user->id === $content->user_id;
    }
}