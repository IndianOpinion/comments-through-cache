<?php

declare(strict_types=1);

namespace IndianOpinion\CommentsThroughCache;

/**
 * Purges a public post's pages when it stops being public (C21a).
 *
 * A post withdrawn from the public (made private, draft or pending, given a
 * password, trashed or deleted) may have a cached anonymous copy that shows
 * it and its comments. After the change the post is no longer public, so its
 * purge set would be empty (C21). The set is therefore built just before the
 * change, while the post is still public, and sent with the rest of the
 * queue at shutdown. A post that was never public builds an empty set and
 * sends nothing.
 *
 * Trashing is caught on wp_trash_post, before core renames the slug with a
 * "__trashed" suffix, so the URL purged is the one that was cached.
 */
final class VisibilityListener
{
    public const REASON = 'post_withdrawn';

    public function __construct(private PurgeQueue $queue)
    {
    }

    /**
     * Handler for pre_post_update: runs before the row is written.
     *
     * @param mixed $data The post fields about to be saved.
     */
    public function onPreUpdate(mixed $postId = 0, mixed $data = null): void
    {
        if (!is_array($data)) {
            return;
        }
        $status = (string) ($data['post_status'] ?? '');
        $password = (string) ($data['post_password'] ?? '');
        if ($status === 'publish' && $password === '') {
            return; // Still public after the save: comment events cover it.
        }
        $this->queue->capture((int) $postId, self::REASON);
    }

    /**
     * Handler for wp_trash_post and before_delete_post.
     */
    public function onRemove(mixed $postId = 0): void
    {
        $this->queue->capture((int) $postId, self::REASON);
    }
}
