<?php

declare(strict_types=1);

namespace IndianOpinion\CommentsThroughCache\Tests\Unit;

use IndianOpinion\CommentsThroughCache\Plugin;
use IndianOpinion\CommentsThroughCache\Tests\Fakes\FakeHttpClient;
use IndianOpinion\CommentsThroughCache\Tests\Fakes\FakeResponse;
use IndianOpinion\CommentsThroughCache\Tests\TestCase;

/**
 * C27a: an approved comment moved to another post purges both posts.
 * Driven through the hooks core fires in wp_update_comment().
 */
final class MovedCommentTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    /** @var list<string> */
    private array $reasons = [];

    protected function setUp(): void
    {
        parent::setUp();
        (new Plugin($this->config([]), $this->logger(), new FakeResponse(), new FakeHttpClient()))->register();
        add_action('comments_through_cache_purge', function (array $urls, string $reason): void {
            $this->urls = array_merge($this->urls, $urls);
            $this->reasons[] = $reason;
        }, 10, 2);
        \WpStub::addPost(12, ['post_name' => 'source']);
        \WpStub::addPost(13, ['post_name' => 'destination']);
    }

    /**
     * What wp_update_comment() does: filter the new data with the old
     * comment, save, then fire edit_comment.
     *
     * @param array<string, string> $changes
     */
    private function update(int $id, array $changes): void
    {
        $comment = \WpStub::$comments[$id];
        $old = get_object_vars($comment);
        $data = array_merge($old, $changes);
        $data = apply_filters('wp_update_comment_data', $data, $old, $changes);
        foreach ($changes as $field => $value) {
            $comment->$field = $value;
        }
        do_action('edit_comment', $id, $data);
    }

    public function testMovingAnApprovedCommentPurgesSourceAndDestination(): void
    {
        \WpStub::addComment(2, ['comment_post_ID' => '12', 'comment_approved' => '1']);
        $this->update(2, ['comment_post_ID' => '13']);
        do_action('shutdown');

        $this->assertContains('https://example.com/source/', $this->urls);
        $this->assertContains('https://example.com/destination/', $this->urls);
        $this->assertContains('approved_comment_moved', $this->reasons);
    }

    public function testMovingAHeldCommentPurgesNothing(): void
    {
        \WpStub::addComment(2, ['comment_post_ID' => '12', 'comment_approved' => '0']);
        $this->update(2, ['comment_post_ID' => '13']);
        do_action('shutdown');

        $this->assertSame([], $this->urls);
    }

    public function testEditWithoutAMovePurgesOnlyItsPost(): void
    {
        \WpStub::addComment(2, ['comment_post_ID' => '12', 'comment_approved' => '1']);
        $this->update(2, ['comment_author' => 'Edited Name']);
        do_action('shutdown');

        $this->assertContains('https://example.com/source/', $this->urls);
        $this->assertNotContains('https://example.com/destination/', $this->urls);
        $this->assertSame(['approved_comment_edited'], $this->reasons);
    }
}
