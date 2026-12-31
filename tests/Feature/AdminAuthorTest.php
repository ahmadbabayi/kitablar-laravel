<?php

namespace Tests\Feature;

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminAuthorTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_index_lists_people_with_book_counts_and_search(): void
    {
        $admin = $this->adminUser();
        $linked = $this->catalogPerson('Linked Author');
        $unassigned = $this->catalogPerson('Lonely Author');
        $bookOne = $this->catalogBook(['title' => 'Book One']);
        $bookTwo = $this->catalogBook(['title' => 'Book Two']);
        $this->attachAuthor($bookOne, $linked);
        $this->attachAuthor($bookTwo, $linked, 1);

        $this->actingAs($admin)
            ->get('/admin/authors')
            ->assertOk()
            ->assertSee('Linked Author')
            ->assertSee('Lonely Author')
            // Two distinct books are counted once each, across every role.
            ->assertSee('2 books')
            ->assertSee('No books yet');

        $this->actingAs($admin)
            ->get('/admin/authors?q=Lonely')
            ->assertOk()
            ->assertSee('Lonely Author')
            ->assertDontSee('Linked Author');
    }

    public function test_index_can_filter_to_people_with_no_book_links(): void
    {
        $admin = $this->adminUser();
        $linked = $this->catalogPerson('Assigned Author');
        $unassigned = $this->catalogPerson('Discoverable Author');
        $book = $this->catalogBook(['title' => 'Some Book']);
        $this->attachAuthor($book, $linked);

        $this->actingAs($admin)
            ->get('/admin/authors?assignment=unassigned')
            ->assertOk()
            ->assertSee('Discoverable Author')
            ->assertDontSee('Assigned Author');

        $this->actingAs($admin)
            ->get('/admin/authors?assignment=assigned')
            ->assertOk()
            ->assertSee('Assigned Author')
            ->assertDontSee('Discoverable Author');
    }

    public function test_index_paginates_authors(): void
    {
        $admin = $this->adminUser();

        for ($i = 1; $i <= 30; $i++) {
            $this->catalogPerson(sprintf('Author %02d', $i));
        }

        $first = $this->actingAs($admin)->get('/admin/authors?page=1')->assertOk();
        $first->assertSee('Author 01');
        $first->assertDontSee('Author 30');

        $second = $this->actingAs($admin)->get('/admin/authors?page=2')->assertOk();
        $second->assertSee('Author 30');
        $second->assertDontSee('Author 01');
    }

    public function test_create_stores_a_person_and_audits_and_is_immediately_discoverable(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post('/admin/authors', ['name' => '  New Person  '])
            ->assertRedirect(route('admin.authors.index'));

        $person = Person::query()->where('name', 'New Person')->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'author.created',
            'auditable_type' => Person::class,
            'auditable_id' => $person->id,
        ]);

        // The new person has no book links but is already listed, so it can be
        // found and later assigned to a book.
        $this->actingAs($admin)
            ->get('/admin/authors')
            ->assertOk()
            ->assertSee('New Person')
            ->assertSee('No books yet');
    }

    public function test_create_rejects_a_blank_name_without_storing(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post('/admin/authors', ['name' => '   '])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_rename_updates_the_shared_name_and_keeps_every_link(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Old Shared Name');
        $authorBook = $this->catalogBook(['title' => 'Author Book']);
        $translatorBook = $this->catalogBook(['title' => 'Translator Book']);
        $this->attachAuthor($authorBook, $person);
        $this->attachTranslator($translatorBook, $person);

        $this->actingAs($admin)
            ->put('/admin/authors/'.$person, ['name' => 'New Shared Name'])
            ->assertRedirect(route('admin.authors.edit', $person));

        $this->assertDatabaseHas('people', ['id' => $person, 'name' => 'New Shared Name']);
        $this->assertDatabaseHas('book_person', ['book_id' => $authorBook, 'person_id' => $person, 'role' => 'author']);
        $this->assertDatabaseHas('book_person', ['book_id' => $translatorBook, 'person_id' => $person, 'role' => 'translator']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'author.updated',
            'auditable_id' => $person,
        ]);
    }

    public function test_edit_screen_explains_the_name_is_shared(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Shared Warning');
        $book = $this->catalogBook(['title' => 'Warning Book']);
        $this->attachAuthor($book, $person);

        $this->actingAs($admin)
            ->get('/admin/authors/'.$person.'/edit')
            ->assertOk()
            ->assertSee('Shared Warning')
            ->assertSee('shared name')
            ->assertSee('Linked to 1 book');
    }

    public function test_deleting_an_unlinked_person_succeeds_and_audits(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Unlinked Person');

        $this->actingAs($admin)
            ->delete('/admin/authors/'.$person)
            ->assertRedirect(route('admin.authors.index'));

        $this->assertDatabaseMissing('people', ['id' => $person]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'author.deleted',
            'auditable_id' => $person,
        ]);
    }

    public function test_confirm_delete_hides_the_delete_action_for_a_linked_person(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Linked Person');
        $book = $this->catalogBook(['title' => 'Linked Book']);
        $this->attachAuthor($book, $person);

        $this->actingAs($admin)
            ->get('/admin/authors/'.$person.'/delete')
            ->assertOk()
            ->assertSee('cannot be deleted')
            ->assertDontSee('action="'.route('admin.authors.destroy', $person).'"', false);

        // An unlinked person still gets the delete form.
        $free = $this->catalogPerson('Free Person');
        $this->actingAs($admin)
            ->get('/admin/authors/'.$free.'/delete')
            ->assertOk()
            ->assertSee('action="'.route('admin.authors.destroy', $free).'"', false);
    }

    public function test_delete_is_blocked_for_a_person_linked_as_an_author(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Author Link');
        $book = $this->catalogBook(['title' => 'Author Link Book']);
        $this->attachAuthor($book, $person);

        $this->actingAs($admin)
            ->delete('/admin/authors/'.$person)
            ->assertSessionHasErrors('author');

        $this->assertDatabaseHas('people', ['id' => $person]);
        $this->assertDatabaseHas('book_person', ['book_id' => $book, 'person_id' => $person, 'role' => 'author']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_delete_is_blocked_for_a_translator_link_on_a_non_public_book(): void
    {
        $admin = $this->adminUser();
        $person = $this->catalogPerson('Translator Link');
        // A draft, unpublished book still counts as a link.
        $book = $this->catalogBook(['title' => 'Draft Book', 'status' => 'draft']);
        $this->attachTranslator($book, $person);

        $this->actingAs($admin)
            ->delete('/admin/authors/'.$person)
            ->assertSessionHasErrors('author');

        $this->assertDatabaseHas('people', ['id' => $person]);
        $this->assertDatabaseHas('book_person', ['book_id' => $book, 'person_id' => $person, 'role' => 'translator']);
    }

    public function test_non_admins_cannot_manage_authors(): void
    {
        $person = $this->catalogPerson('Guarded Person');
        $book = $this->catalogBook(['title' => 'Guarded Book']);
        $this->attachAuthor($book, $person);

        $this->get('/admin/authors')->assertRedirect(route('login'));

        $member = $this->memberUser();

        $this->actingAs($member)->get('/admin/authors')->assertForbidden();
        $this->actingAs($member)->get('/admin/authors/create')->assertForbidden();
        $this->actingAs($member)->post('/admin/authors', ['name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($member)->get('/admin/authors/'.$person.'/edit')->assertForbidden();
        $this->actingAs($member)->put('/admin/authors/'.$person, ['name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($member)->get('/admin/authors/'.$person.'/delete')->assertForbidden();
        $this->actingAs($member)->delete('/admin/authors/'.$person)->assertForbidden();

        $this->assertDatabaseMissing('people', ['name' => 'Sneaky']);
        $this->assertDatabaseHas('people', ['id' => $person, 'name' => 'Guarded Person']);
    }
}
