<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    /**
     * 見られるのは、公開ポストは誰でも、下書きは本人だけ。
     */
    public function view(User $user, Post $post): bool
    {
        return ! $post->isDraft() || $user->id === $post->user_id;
    }

    /**
     * リプライといいねができるのは公開ポストだけ。下書きは本人でもできない。
     */
    public function interact(User $user, Post $post): bool
    {
        return ! $post->isDraft();
    }

    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }
}
