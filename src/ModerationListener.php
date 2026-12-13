<?php

declare(strict_types=1);

namespace IndianOpinion\CommentsThroughCache;

/**
 * Turns comment events into queued purges (C22 to C28).
 *
 * Core reports statuses as "approved", "unapproved", "spam", "trash" and, for
 * a permanent delete, "delete". The raw values "1" and "0" are mapped too.
 *
 * Block notes (WordPress 6.9 and later) are comments of type "note" that core
 * inserts approved but never shows to readers, so they do not purge (C28a).
 */
final class ModerationListener
{
    public function __construct(private PurgeQueue $queue)
    {
    }

    /**
     * Handler for wp_insert_comment (C22, C23).
     */
    public function onInsert(mixed $commentId = 0, mixed $comment = null): void
    {
        if (!$comment instanceof \WP_Comment) {
            return;
        }
        $status = self::normalise((string) $comment->comment_approved);
        if ($status !== 'approved') {
            return;
        }
        $this->maybeQueue($comment, 'approved', 'new', 'comment_approved_on_post');
    }

    /**
     * Handler for transition_comment_status (C24 to C26, C28).
     */
    public function onTransition(mixed $new = '', mixed $old = '', mixed $comment = null): void
    {
        if (!$comment instanceof \WP_Comment) {
            return;
        }
        $new = self::normalise((string) $new);
        $old = self::normalise((string) $old);
        if ($new === $old) {
            return; // C26.
        }
        if ($new === 'approved') {
            $this->maybeQueue($comment, $new, $old, 'status_to_approved');
        } elseif ($old === 'approved') {
            $this->maybeQueue($comment, $new, $old, 'status_from_approved');
        }
    }

    /**
     * Handler for edit_comment (C27).
     */
    public function onEdit(mixed $commentId = 0): void
    {
        $comment = get_comment((int) $commentId);
        if (!$comment instanceof \WP_Comment) {
            return;
        }
        if (self::normalise((string) $comment->comment_approved) !== 'approved') {
            return;
        }
        $this->maybeQueue($comment, 'approved', 'approved', 'approved_comment_edited');
    }

    /**
     * Filter wp_update_comment_data (C27a). Runs before an edit is saved,
     * with the comment as it was. When an approved comment moves to another
     * post, the post it leaves is queued here: edit_comment only gives the
     * comment after the move, so it can queue the destination alone.
     *
     * @param mixed $data The fields about to be saved, returned unchanged.
     * @param mixed $old  The comment before the edit, as an array.
     */
    public function onUpdateData(mixed $data = null, mixed $old = null): mixed
    {
        if (!is_array($data) || !is_array($old) || !isset($data['comment_post_ID'], $old['comment_post_ID'], $old['comment_ID'])) {
            return $data;
        }
        $from = (int) $old['comment_post_ID'];
        if ($from <= 0 || $from === (int) $data['comment_post_ID']) {
            return $data;
        }
        if (self::normalise((string) ($old['comment_approved'] ?? '')) !== 'approved') {
            return $data;
        }
        $comment = get_comment((int) $old['comment_ID']);
        if ($comment instanceof \WP_Comment) {
            $new = self::normalise((string) ($data['comment_approved'] ?? $old['comment_approved']));
            $this->maybeQueue($comment, $new, 'approved', 'approved_comment_moved', $from);
        }
        return $data;
    }

    public static function normalise(string $status): string
    {
        return match ($status) {
            '1', 'approve', 'approved' => 'approved',
            '0', 'hold', 'unapproved' => 'unapproved',
            default => $status,
        };
    }

    private function maybeQueue(\WP_Comment $comment, string $new, string $old, string $reason, ?int $postId = null): void
    {
        $default = (string) $comment->comment_type !== 'note';
        if (!(bool) apply_filters('comments_through_cache_should_purge', $default, $comment, $new, $old)) {
            return;
        }
        $this->queue->add($postId ?? (int) $comment->comment_post_ID, $reason);
    }
}
