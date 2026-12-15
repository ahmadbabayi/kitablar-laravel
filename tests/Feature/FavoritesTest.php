<?php

namespace Tests\Feature;

use App\Models\BookFavorite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class FavoritesTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_member_can_favorite_a_public_book_and_see_it_in_their_list(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Favorite Book', 'slug' => 'favorite-book']);

        $this->actingAs($member)
            ->post('/account/favorites/'.$bookId)
            ->assertRedirect();

        $this->assertDatabaseHas('book_favorites', [
            'user_id' => $member->id,
            'book_id' => $bookId,
        ]);

        $this->actingAs($member)
            ->get('/account/favorites')
            ->assertOk()
            ->assertSee('Favorite Book')
            ->assertSee('href="'.route('books.show', 'favorite-book').'"', false);
    }

    public function test_adding_the_same_favorite_twice_does_not_create_duplicates(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Duplicate Book']);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();
        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();

        $this->assertSame(1, BookFavorite::query()->count());
    }

    public function test_guest_cannot_use_favorites(): void
    {
        $bookId = $this->catalogBook(['title' => 'Guest Book']);

        $this->get('/account/favorites')->assertRedirect(route('login'));
        $this->post('/account/favorites/'.$bookId)->assertRedirect(route('login'));
        $this->delete('/account/favorites/'.$bookId)->assertRedirect(route('login'));

        $this->assertSame(0, BookFavorite::query()->count());
    }

    public function test_favorites_are_private_to_the_owner(): void
    {
        $owner = $this->memberUser();
        $other = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Private Favorite Book']);

        $this->actingAs($owner)->post('/account/favorites/'.$bookId)->assertRedirect();

        $this->actingAs($other)
            ->get('/account/favorites')
            ->assertOk()
            ->assertDontSee('Private Favorite Book');

        // The other member cannot remove someone else's favorite either.
        $this->actingAs($other)->delete('/account/favorites/'.$bookId)->assertRedirect();

        $this->assertDatabaseHas('book_favorites', [
            'user_id' => $owner->id,
            'book_id' => $bookId,
        ]);
    }

    public function test_unpublished_books_cannot_be_favorited(): void
    {
        $member = $this->memberUser();
        $draft = $this->catalogBook(['title' => 'Draft Book', 'status' => 'draft']);
        $removed = $this->catalogBook(['title' => 'Removed Book', 'status' => 'published', 'removed_at' => now()]);

        $this->actingAs($member)->post('/account/favorites/'.$draft)->assertNotFound();
        $this->actingAs($member)->post('/account/favorites/'.$removed)->assertNotFound();

        $this->assertSame(0, BookFavorite::query()->count());
    }

    public function test_member_can_remove_a_favorite_after_the_book_is_unpublished(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Soon Private', 'status' => 'published']);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();

        DB::table('books')->where('id', $bookId)->update(['status' => 'draft']);

        $this->actingAs($member)->delete('/account/favorites/'.$bookId)->assertRedirect();

        $this->assertSame(0, BookFavorite::query()->count());
    }

    public function test_favorites_list_hides_details_of_books_that_are_no_longer_public(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Secret Unpublished Title', 'status' => 'published']);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();

        DB::table('books')->where('id', $bookId)->update(['status' => 'draft']);

        $this->actingAs($member)
            ->get('/account/favorites')
            ->assertOk()
            ->assertSee('This book is no longer available.')
            ->assertDontSee('Secret Unpublished Title');
    }

    public function test_favoriting_a_book_does_not_grant_edit_permission(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Read Only Favorite']);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();

        $this->actingAs($member)->get('/account/submissions/'.$bookId.'/edit')->assertForbidden();
        $this->actingAs($member)->put('/account/submissions/'.$bookId, [
            'title' => 'Should Not Change',
        ])->assertForbidden();

        $this->assertDatabaseHas('books', ['id' => $bookId, 'title' => 'Read Only Favorite']);
    }

    public function test_public_book_page_exposes_favorite_action_to_members_and_login_prompt_to_guests(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Page Favorite Book', 'slug' => 'page-favorite-book']);

        $this->get('/books/page-favorite-book')
            ->assertOk()
            ->assertSee('Log in')
            ->assertSee('to save this book to your favorites.');

        $this->actingAs($member)
            ->get('/books/page-favorite-book')
            ->assertOk()
            ->assertSee('Add to favorites')
            ->assertSee('action="'.route('account.favorites.store', $bookId).'"', false);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();

        $this->actingAs($member)
            ->get('/books/page-favorite-book')
            ->assertOk()
            ->assertSee('Remove from favorites')
            ->assertSee('action="'.route('account.favorites.destroy', $bookId).'"', false);
    }

    public function test_favorites_route_requires_authentication(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Auth Favorite']);

        $this->actingAs($member)->post('/account/favorites/'.$bookId)->assertRedirect();
        $this->assertDatabaseHas('book_favorites', ['user_id' => $member->id, 'book_id' => $bookId]);
    }
}
