<?php

use App\Models\Comment;
use App\Models\CommentVote;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('discussion page renders author header above comment body and persists comments', function () {
    $author = User::factory()->create(['name' => 'Karandeep Gohain', 'username' => 'karangohain9']);
    $thread = Thread::factory()->create();

    $this->actingAs($author)
        ->post(route('comments.store', $thread->openingPost), [
            'body' => 'Skills matter more. Companies want people who can actually solve problems.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $response = $this->get(route('threads.show', $thread))->assertOk();
    $html = $response->getContent();

    $response->assertSee('Karandeep Gohain')
        ->assertSee('@karangohain9')
        ->assertSee('Skills matter more. Companies want people who can actually solve problems.')
        ->assertSee('Reply');

    $comment = Comment::query()->latest('id')->firstOrFail();
    $commentPos = strpos($html, 'id="comment-'.$comment->id.'"');
    expect($commentPos)->not->toBeFalse();
    $commentBlock = substr($html, $commentPos);

    // Author header must appear BEFORE the comment body and actions
    $authorPos = strpos($commentBlock, 'Karandeep Gohain');
    $handlePos = strpos($commentBlock, '@karangohain9');
    $bodyPos = strpos($commentBlock, 'Skills matter more. Companies want people who can actually solve problems.');
    $actionsPos = strpos($commentBlock, 'adda-comment-actions');

    expect($authorPos)->not->toBeFalse()
        ->and($handlePos)->toBeGreaterThan($authorPos)
        ->and($bodyPos)->toBeGreaterThan($handlePos)
        ->and($actionsPos)->toBeGreaterThan($bodyPos);
});

test('members can reply to another users comment, reply to own comment, and build multi-level nested replies', function () {
    $userA = User::factory()->create(['name' => 'Karandeep Gohain', 'username' => 'karangohain9']);
    $userB = User::factory()->create(['name' => 'Aniket Karpurkayastha', 'username' => 'aniket']);
    $thread = Thread::factory()->create();
    $post = $thread->openingPost;

    // 1. Root comment by userA
    $root = Comment::create([
        'post_id' => $post->id,
        'user_id' => $userA->id,
        'body' => 'Root comment message.',
    ]);

    // 2. Reply to userA's comment by userB (AJAX JSON request verifies no-reload response too)
    $replyRes = $this->actingAs($userB)
        ->postJson(route('comments.store', $post), [
            'body' => 'I agree, but practical skills alone might not be enough.',
            'parent_id' => $root->id,
            'depth' => 1,
        ])
        ->assertCreated()
        ->assertJson([
            'post_id' => $post->id,
            'parent_id' => $root->id,
        ]);

    $reply1Id = $replyRes->json('id');

    // 3. Reply to own comment / nested reply by userA
    $this->actingAs($userA)
        ->post(route('comments.store', $post), [
            'body' => 'That is true. Both have their own importance.',
            'parent_id' => $reply1Id,
        ])
        ->assertRedirect(route('threads.show', $thread));

    // 4. Reply to own root comment
    $this->actingAs($userA)
        ->post(route('comments.store', $post), [
            'body' => 'Follow-up note on my own comment.',
            'parent_id' => $root->id,
        ])
        ->assertRedirect(route('threads.show', $thread));

    $nested = Comment::query()->where('parent_id', $reply1Id)->firstOrFail();
    expect($nested->parent_id)->toBe($reply1Id)
        ->and($nested->post_id)->toBe($post->id);

    // Reload page and verify nested DOM hierarchy persists in order
    $pageHtml = $this->get(route('threads.show', $thread))
        ->assertOk()
        ->getContent();

    $rootBlockPos = strpos($pageHtml, 'id="comment-'.$root->id.'"');
    $child1Pos = strpos($pageHtml, 'id="comment-'.$reply1Id.'"');
    $child2Pos = strpos($pageHtml, 'id="comment-'.$nested->id.'"');

    expect($rootBlockPos)->not->toBeFalse()
        ->and($child1Pos)->toBeGreaterThan($rootBlockPos)
        ->and($child2Pos)->toBeGreaterThan($child1Pos)
        ->and($pageHtml)->toContain('Replying to <strong>@aniket</strong>');
});

test('comment like and dislike voting toggles, switches, enforces uniqueness, and works on nested replies', function () {
    $author = User::factory()->create();
    $voterOne = User::factory()->create();
    $voterTwo = User::factory()->create();
    $thread = Thread::factory()->create();

    $parent = Comment::create([
        'post_id' => $thread->openingPost->id,
        'user_id' => $author->id,
        'body' => 'Votable parent comment.',
    ]);
    $child = Comment::create([
        'post_id' => $thread->openingPost->id,
        'parent_id' => $parent->id,
        'user_id' => $author->id,
        'body' => 'Votable nested reply.',
    ]);

    // Like comment (+1)
    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $parent), ['vote_type' => 1])
        ->assertOk()
        ->assertJson(['likes_count' => 1, 'dislikes_count' => 0, 'user_vote' => 1]);

    // Click Like again -> removes like
    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $parent), ['vote_type' => 1])
        ->assertOk()
        ->assertJson(['likes_count' => 0, 'dislikes_count' => 0, 'user_vote' => null]);

    // Dislike (-1), then switch from Dislike to Like, then Like to Dislike
    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $parent), ['vote_type' => -1])
        ->assertOk()
        ->assertJson(['likes_count' => 0, 'dislikes_count' => 1, 'user_vote' => -1]);

    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $parent), ['vote_type' => 1])
        ->assertOk()
        ->assertJson(['likes_count' => 1, 'dislikes_count' => 0, 'user_vote' => 1]);

    // Second user likes the same comment -> 2 likes
    $this->actingAs($voterTwo)
        ->postJson(route('comments.vote', $parent), ['vote_type' => 1])
        ->assertOk()
        ->assertJson(['likes_count' => 2, 'dislikes_count' => 0, 'user_vote' => 1]);

    // voterOne switches Like -> Dislike -> 1 like, 1 dislike
    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $parent), ['vote_type' => -1])
        ->assertOk()
        ->assertJson(['likes_count' => 1, 'dislikes_count' => 1, 'user_vote' => -1]);

    expect(CommentVote::where('comment_id', $parent->id)->count())->toBe(2)
        ->and($parent->fresh()->likes_count)->toBe(1)
        ->and($parent->fresh()->dislikes_count)->toBe(1);

    // Direct DB duplicate insert blocked by unique constraint
    expect(fn () => DB::table('comment_votes')->insert([
        'comment_id' => $parent->id,
        'user_id' => $voterOne->id,
        'vote_type' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // Voting on nested reply also persists accurately
    $this->actingAs($voterOne)
        ->postJson(route('comments.vote', $child), ['vote_type' => 1])
        ->assertOk()
        ->assertJson(['likes_count' => 1, 'dislikes_count' => 0, 'user_vote' => 1]);
});

test('comment security enforces auth, parent post validation, ownership, suspension, and XSS escaping', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $suspended = User::factory()->create(['suspended_until' => now()->addDays(2)]);

    $threadA = Thread::factory()->create();
    $threadB = Thread::factory()->create();
    $otherPostComment = Comment::create([
        'post_id' => $threadB->openingPost->id,
        'user_id' => $owner->id,
        'body' => 'Belongs to thread B.',
    ]);

    $ownComment = Comment::create([
        'post_id' => $threadA->openingPost->id,
        'user_id' => $owner->id,
        'body' => 'Thread A root comment.',
    ]);

    // Guests cannot comment or vote
    $this->postJson(route('comments.store', $threadA->openingPost), ['body' => 'Guest reply'])->assertUnauthorized();
    $this->postJson(route('comments.vote', $ownComment), ['vote_type' => 1])->assertUnauthorized();

    // Suspended users cannot reply or vote
    $this->actingAs($suspended)->postJson(route('comments.store', $threadA->openingPost), ['body' => 'Suspended'])->assertForbidden();
    $this->actingAs($suspended)->postJson(route('comments.vote', $ownComment), ['vote_type' => 1])->assertForbidden();

    // Cannot reply with parent_id belonging to another post/thread
    $this->actingAs($owner)
        ->postJson(route('comments.store', $threadA->openingPost), [
            'body' => 'Cross-thread parent spoof.',
            'parent_id' => $otherPostComment->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    // Empty / invalid comments rejected
    $this->actingAs($owner)
        ->postJson(route('comments.store', $threadA->openingPost), ['body' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors('body');

    // Invalid vote_type rejected
    $this->actingAs($owner)
        ->postJson(route('comments.vote', $ownComment), ['vote_type' => 5])
        ->assertStatus(422);

    // Intruder cannot edit or delete owner's comment
    $this->actingAs($intruder)->get(route('comments.edit', $ownComment))->assertForbidden();
    $this->actingAs($intruder)->put(route('comments.update', $ownComment), ['body' => 'Hijacked'])->assertForbidden();
    $this->actingAs($intruder)->delete(route('comments.destroy', $ownComment))->assertForbidden();

    // Mass-assignment cannot spoof likes_count or dislikes_count
    $spoofed = Comment::create([
        'post_id' => $threadA->openingPost->id,
        'user_id' => $owner->id,
        'body' => '<script>alert("xss")</script> Safe text',
        'likes_count' => 999,
        'dislikes_count' => 888,
    ]);

    expect((int) $spoofed->fresh()->likes_count)->toBe(0)
        ->and((int) $spoofed->fresh()->dislikes_count)->toBe(0);

    // XSS payload must be escaped in HTML response
    $this->get(route('threads.show', $threadA))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert("xss")</script>', false);
});

test('original discussion post and replies expose reply button with author mention data and root comment persistence', function () {
    $opAuthor = User::factory()->create(['name' => 'Original Author', 'username' => 'op_author']);
    $replyPostAuthor = User::factory()->create(['name' => 'Reply Post Author', 'username' => 'reply_author']);
    $commentAuthor = User::factory()->create(['name' => 'Comment Author', 'username' => 'comment_author']);
    $nestedAuthor = User::factory()->create(['name' => 'Nested Author', 'username' => 'nested_author']);
    $replier = User::factory()->create(['name' => 'Replier User', 'username' => 'replier_user']);

    $thread = Thread::factory()->create(['user_id' => $opAuthor->id]);
    $openingPost = $thread->openingPost;
    $openingPost->update(['user_id' => $opAuthor->id]);

    $replyPost = Post::factory()->create([
        'thread_id' => $thread->id,
        'user_id' => $replyPostAuthor->id,
        'is_opening' => false,
    ]);

    $existingComment = Comment::create([
        'post_id' => $openingPost->id,
        'user_id' => $commentAuthor->id,
        'body' => 'Existing root comment.',
    ]);

    $nestedComment = Comment::create([
        'post_id' => $openingPost->id,
        'parent_id' => $existingComment->id,
        'user_id' => $nestedAuthor->id,
        'body' => 'Existing nested reply.',
    ]);

    $html = $this->actingAs($replier)
        ->get(route('threads.show', $thread))
        ->assertOk()
        ->getContent();

    // Original post and reply post both expose Reply controls with target @username metadata
    expect($html)
        ->toContain('data-post-reply-toggle="'.$openingPost->id.'"')
        ->toContain('data-reply-username="op_author"')
        ->toContain('id="post-reply-panel-'.$openingPost->id.'"')
        ->toContain('data-post-reply-banner')
        ->toContain('data-post-reply-cancel="'.$openingPost->id.'"')
        ->toContain('data-post-reply-toggle="'.$replyPost->id.'"')
        ->toContain('data-reply-username="reply_author"')
        // Individual comment and nested reply retain Reply controls with their own author usernames
        ->toContain('data-comment-reply-toggle="'.$existingComment->id.'"')
        ->toContain('data-reply-username="comment_author"')
        ->toContain('data-comment-reply-toggle="'.$nestedComment->id.'"')
        ->toContain('data-reply-username="nested_author"');

    // Replying to the original discussion stores a root-level comment (parent_id = null), not nested under existingComment
    $rootReplyResponse = $this->actingAs($replier)
        ->postJson(route('comments.store', $openingPost), [
            'body' => '@op_author Great breakdown of the problem.',
        ])
        ->assertCreated()
        ->assertJson([
            'post_id' => $openingPost->id,
            'parent_id' => null,
        ]);

    expect($rootReplyResponse->json('html'))->toContain('data-comment-depth="0"');

    $rootReplyId = $rootReplyResponse->json('id');
    $rootReply = Comment::query()->findOrFail($rootReplyId);
    expect($rootReply->parent_id)->toBeNull()
        ->and($rootReply->post_id)->toBe($openingPost->id);

    // Replying to an individual comment keeps parent_id = existingComment->id
    $commentReplyResponse = $this->actingAs($replier)
        ->postJson(route('comments.store', $openingPost), [
            'body' => '@comment_author Good point on that.',
            'parent_id' => $existingComment->id,
            'depth' => 1,
        ])
        ->assertCreated()
        ->assertJson([
            'post_id' => $openingPost->id,
            'parent_id' => $existingComment->id,
        ]);

    expect($commentReplyResponse->json('html'))->toContain('data-comment-depth="1"');

    // Replying to a nested comment keeps parent_id = nestedComment->id
    $nestedReplyResponse = $this->actingAs($replier)
        ->postJson(route('comments.store', $openingPost), [
            'body' => '@nested_author Following up on your nested reply.',
            'parent_id' => $nestedComment->id,
            'depth' => 2,
        ])
        ->assertCreated()
        ->assertJson([
            'post_id' => $openingPost->id,
            'parent_id' => $nestedComment->id,
        ]);

    expect($nestedReplyResponse->json('html'))->toContain('data-comment-depth="2"');

    expect(Comment::query()->findOrFail($commentReplyResponse->json('id'))->parent_id)->toBe($existingComment->id)
        ->and(Comment::query()->findOrFail($nestedReplyResponse->json('id'))->parent_id)->toBe($nestedComment->id);

    // Reload preserves all replies and mentions
    $this->actingAs($replier)
        ->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('@op_author Great breakdown of the problem.')
        ->assertSee('@comment_author Good point on that.')
        ->assertSee('@nested_author Following up on your nested reply.');
});

test('discussion and comment reply counts stay accurate across zero, single, multiple, nested, and cross-thread comments', function () {
    $opAuthor = User::factory()->create(['username' => 'count_op']);
    $commenter = User::factory()->create(['username' => 'count_c1']);
    $replier = User::factory()->create(['username' => 'count_r1']);

    $thread = Thread::factory()->create(['user_id' => $opAuthor->id]);
    $openingPost = $thread->openingPost;
    $openingPost->update(['user_id' => $opAuthor->id]);

    $otherThread = Thread::factory()->create();
    $unrelatedComment = Comment::create([
        'post_id' => $otherThread->openingPost->id,
        'user_id' => $commenter->id,
        'body' => 'Unrelated discussion comment.',
    ]);

    // 1. Original post with no comments: Reply 0 on both thread view & home feed
    expect((int) $openingPost->fresh()->comments_count)->toBe(0);
    $htmlZero = $this->actingAs($replier)->get(route('threads.show', $thread))->assertOk()->getContent();
    expect($htmlZero)
        ->toContain('data-post-reply-count="'.$openingPost->id.'">0</span>')
        ->toMatch('/data-discussion-replies-bar="'.$openingPost->id.'"\s+hidden/');

    $homeZero = $this->get(route('home'))->assertOk()->getContent();
    expect($homeZero)->toContain('id="feed-post-'.$openingPost->id.'"');

    // 2. Original post with one comment: Reply 1, and individual comment has Reply 0
    $root1Res = $this->actingAs($commenter)
        ->postJson(route('comments.store', $openingPost), ['body' => 'First comment.'])
        ->assertCreated()
        ->assertJson([
            'post_id' => $openingPost->id,
            'post_comments_count' => 1,
            'parent_replies_count' => null,
        ]);
    $root1Id = (int) $root1Res->json('id');

    expect((int) $openingPost->fresh()->comments_count)->toBe(1);
    $htmlOne = $this->actingAs($replier)->get(route('threads.show', $thread))->assertOk()->getContent();
    expect($htmlOne)
        ->toContain('data-post-reply-count="'.$openingPost->id.'">1</span>')
        ->toContain('Show replies (1)')
        ->toContain('data-comment-reply-count="'.$root1Id.'">0</span>');

    // 3 & 4 & 5 & 6. Multiple root comments + 2 direct replies to root1 + 1 deeper grandchild nested reply
    $this->actingAs($replier)
        ->postJson(route('comments.store', $openingPost), ['body' => 'Second root comment.'])
        ->assertCreated()
        ->assertJson(['post_comments_count' => 2]);

    $direct1Id = (int) $this->actingAs($replier)
        ->postJson(route('comments.store', $openingPost), [
            'body' => 'Direct nested reply one.',
            'parent_id' => $root1Id,
            'depth' => 1,
        ])
        ->assertCreated()
        ->assertJson([
            'post_comments_count' => 3,
            'parent_replies_count' => 1,
        ])
        ->json('id');

    $this->actingAs($opAuthor)
        ->postJson(route('comments.store', $openingPost), [
            'body' => 'Direct nested reply two.',
            'parent_id' => $root1Id,
            'depth' => 1,
        ])
        ->assertCreated()
        ->assertJson([
            'post_comments_count' => 4,
            'parent_replies_count' => 2,
        ]);

    $grandchildId = (int) $this->actingAs($commenter)
        ->postJson(route('comments.store', $openingPost), [
            'body' => 'Grandchild reply under direct1.',
            'parent_id' => $direct1Id,
            'depth' => 2,
        ])
        ->assertCreated()
        ->assertJson([
            'post_comments_count' => 5,
            'parent_replies_count' => 1,
        ])
        ->json('id');

    // Persisted DB comments_count equals all 5 comments/replies on this thread, unaffected by unrelatedComment
    expect((int) $openingPost->fresh()->comments_count)->toBe(5)
        ->and((int) $otherThread->openingPost->fresh()->comments_count)->toBe(1)
        ->and(Comment::find($root1Id)->visibleReplies()->count())->toBe(2)
        ->and(Comment::find($direct1Id)->visibleReplies()->count())->toBe(1)
        ->and(Comment::find($grandchildId)->visibleReplies()->count())->toBe(0);

    // Refresh page and verify counts & Show replies controls render accurately at both levels
    $htmlFull = $this->actingAs($replier)->get(route('threads.show', $thread))->assertOk()->getContent();
    expect($htmlFull)
        ->toContain('5 replies')
        ->toContain('data-post-reply-count="'.$openingPost->id.'">5</span>')
        ->toContain('data-discussion-replies-toggle="'.$openingPost->id.'"')
        ->toContain('Show replies (5)')
        ->toContain('data-comment-reply-count="'.$root1Id.'">2</span>')
        ->toContain('data-comment-replies-toggle="'.$root1Id.'"')
        ->toContain('Show replies (2)')
        ->toContain('data-comment-reply-count="'.$direct1Id.'">1</span>')
        ->toContain('Show replies (1)')
        ->toContain('data-comment-reply-count="'.$grandchildId.'">0</span>');

    // Guest view also displays accurate reply counts and Show replies controls
    $guestHtml = $this->app['auth']->guard()->logout() ?? null;
    auth()->logout();
    $this->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('data-post-reply-count="'.$openingPost->id.'">5</span>', false)
        ->assertSee('Show replies (5)', false)
        ->assertSee('data-comment-reply-count="'.$root1Id.'">2</span>', false)
        ->assertSee('data-comment-reply-count="'.$grandchildId.'">0</span>', false);

    // Home feed card for the opening post shows Reply 5 instead of Reply 0
    $this->get(route('home', ['tab' => 'latest']))
        ->assertOk()
        ->assertSee('Reply <span>5</span>', false);

    // Soft-deleting leaf grandchild decrements counts cleanly to 4
    $this->actingAs($commenter)
        ->delete(route('comments.destroy', Comment::findOrFail($grandchildId)))
        ->assertRedirect();

    expect((int) $openingPost->fresh()->comments_count)->toBe(4)
        ->and(Comment::find($direct1Id)->visibleReplies()->count())->toBe(0);
});
