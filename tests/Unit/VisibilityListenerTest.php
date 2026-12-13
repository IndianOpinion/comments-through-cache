<?php

declare(strict_types=1);

namespace IndianOpinion\CommentsThroughCache\Tests\Unit;

use IndianOpinion\CommentsThroughCache\Plugin;
use IndianOpinion\CommentsThroughCache\Tests\Fakes\FakeHttpClient;
use IndianOpinion\CommentsThroughCache\Tests\Fakes\FakeResponse;
use IndianOpinion\CommentsThroughCache\Tests\TestCase;

/**
 * C21a: a public post withdrawn from the public has its cached pages purged.
 * Driven through the real hooks and the default action purger.
 */
final class VisibilityListenerTest extends TestCase
{
    /** @var list<array{urls: list<string>, reason: string}> */
    private array $purged = [];

    protected function setUp(): void
    {
        parent::setUp();
        (new Plugin($this->config([]), $this->logger(), new FakeResponse(), new FakeHttpClient()))->register();
        $this->purged = [];
        add_action('comments_through_cache_purge', function (array $urls, string $reason): void {
            $this->purged[] = ['urls' => $urls, 'reason' => $reason];
        }, 10, 2);
    }

    /**
     * @return list<string>
     */
    private function purgedUrls(): array
    {
        return array_merge([], ...array_column($this->purged, 'urls'));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function withdrawals(): array
    {
        return [
            'private' => [['post_status' => 'private', 'post_password' => '']],
            'draft' => [['post_status' => 'draft', 'post_password' => '']],
            'pending' => [['post_status' => 'pending', 'post_password' => '']],
            'password' => [['post_status' => 'publish', 'post_password' => 'secret']],
        ];
    }

    /**
     * @param array<string, string> $data
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('withdrawals')]
    public function testUpdateOutOfPublicPurgesTheCachedPages(array $data): void
    {
        $post = \WpStub::addPost(8, ['post_name' => 'canary']);
        do_action('pre_post_update', 8, $data);
        // The row is written after pre_post_update.
        $post->post_status = $data['post_status'];
        $post->post_password = $data['post_password'];
        do_action('shutdown');

        $this->assertCount(1, $this->purged);
        $this->assertSame('post_withdrawn', $this->purged[0]['reason']);
        $this->assertContains('https://example.com/canary/', $this->purgedUrls());
        $this->assertNotEmpty(array_filter($this->purgedUrls(), static fn (string $u): bool => str_contains($u, 'feed')), 'comments feed purged');
    }

    public function testTrashPurgesTheUrlFromBeforeTheTrashedSuffix(): void
    {
        $post = \WpStub::addPost(8, ['post_name' => 'canary']);
        do_action('wp_trash_post', 8, 'publish');
        // Core renames the slug, then pre_post_update fires for the trash.
        $post->post_name = 'canary__trashed';
        do_action('pre_post_update', 8, ['post_status' => 'trash', 'post_password' => '']);
        $post->post_status = 'trash';
        do_action('shutdown');

        $this->assertContains('https://example.com/canary/', $this->purgedUrls());
        $this->assertNotContains('https://example.com/canary__trashed/', $this->purgedUrls());
    }

    public function testPermanentDeleteOfAPublicPostPurges(): void
    {
        \WpStub::addPost(8, ['post_name' => 'canary']);
        do_action('before_delete_post', 8, \WpStub::$posts[8]);
        unset(\WpStub::$posts[8]);
        do_action('shutdown');

        $this->assertContains('https://example.com/canary/', $this->purgedUrls());
    }

    public function testNeverPublicAndStillPublicPostsSendNothing(): void
    {
        \WpStub::addPost(8, ['post_name' => 'draft-only', 'post_status' => 'draft']);
        do_action('pre_post_update', 8, ['post_status' => 'private', 'post_password' => '']);
        do_action('wp_trash_post', 8, 'draft');
        \WpStub::addPost(9, ['post_name' => 'live']);
        do_action('pre_post_update', 9, ['post_status' => 'publish', 'post_password' => '']);
        do_action('shutdown');

        $this->assertSame([], $this->purged);
    }
}
