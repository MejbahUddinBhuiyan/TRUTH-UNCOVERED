<?php

namespace App\Policies;

use App\Models\Article;
use App\Models\User;

class ArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isApprovedContributor();
    }

    public function view(User $user, Article $article): bool
    {
        return $user->isAdmin()
            || ($user->isApprovedContributor() && (int) $article->author_id === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isApprovedContributor();
    }

    public function update(User $user, Article $article): bool
    {
        return $user->isAdmin()
            || ($user->isApprovedContributor() && (int) $article->author_id === (int) $user->getKey());
    }

    public function delete(User $user, Article $article): bool
    {
        return $user->isAdmin();
    }

    public function publish(User $user, Article $article): bool
    {
        return $this->update($user, $article);
    }

    public function unpublish(User $user, Article $article): bool
    {
        return $this->update($user, $article);
    }

    public function archive(User $user, Article $article): bool
    {
        return $this->update($user, $article);
    }
}
