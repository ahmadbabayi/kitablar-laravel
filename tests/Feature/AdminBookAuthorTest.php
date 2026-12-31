<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminBookAuthorTest extends TestCase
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

    /**
     * @return list<int>
     */
    private function authorIds(int $bookId): array
    {
        return DB::table('book_person')
            ->where('book_id', $bookId)
            ->where('role', 'author')
            ->orderBy('sort_order')
            ->orderBy('person_id')
            ->pluck('person_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function test_edit_form_prefills_authors_in_stored_order_and_links_to_the_authors_section(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Edit Authors']);
        $zed = $this->catalogPerson('Zed Author');
        $alpha = $this->catalogPerson('Alpha Author');
        // Stored order is Zed then Alpha; the field must mirror that order, not
        // an alphabetical one.
        $this->attachAuthor($bookId, $zed, 0);
        $this->attachAuthor($bookId, $alpha, 1);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            // A single labelled text field replaces the old multi-select.
            ->assertSee('name="authors"', false)
            ->assertSee('value="Zed Author, Alpha Author"', false)
            ->assertDontSee('author_ids', false)
            ->assertDontSee('author_selection_present', false)
            // The dedicated Authors section is still reachable.
            ->assertSee(route('admin.authors.create'), false)
            ->assertSee('Persian comma')
            ->assertSee('double quotes');
    }

    public function test_mixed_existing_and_new_names_with_both_comma_styles_are_resolved_in_order(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Mixed Authors', 'status' => 'draft']);
        $known = $this->catalogPerson('Known Author');

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Mixed Authors',
                'slug' => 'mixed-authors',
                'status' => 'draft',
                // English comma then a Persian comma; the known name is reused
                // and the unknown one is created.
                'authors' => '  Known Author , Brand New '."\u{060C}".' Another New  ',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $brandNew = (int) DB::table('people')->where('name', 'Brand New')->value('id');
        $anotherNew = (int) DB::table('people')->where('name', 'Another New')->value('id');

        $this->assertGreaterThan(0, $brandNew);
        $this->assertGreaterThan(0, $anotherNew);
        $this->assertSame(1, DB::table('people')->where('name', 'Known Author')->count());

        $this->assertSame([$known, $brandNew, $anotherNew], $this->authorIds($bookId));
    }

    public function test_omitting_the_author_field_leaves_the_current_assignments_alone(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Keep Authors', 'status' => 'draft']);
        $author = $this->catalogPerson('Kept Author');
        $this->attachAuthor($bookId, $author);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Kept Authors renamed',
                'slug' => 'kept-authors',
                'status' => 'draft',
                // No "authors" key at all.
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertSame([$author], $this->authorIds($bookId));
        $this->assertDatabaseHas('books', ['id' => $bookId, 'title' => 'Kept Authors renamed']);
    }

    public function test_a_blank_author_field_clears_only_this_books_assignments(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Clear Authors', 'status' => 'draft']);
        $author = $this->catalogPerson('Cleared Author');
        $this->attachAuthor($bookId, $author);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Clear Authors',
                'slug' => 'clear-authors',
                'status' => 'draft',
                'authors' => '   ',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertSame([], $this->authorIds($bookId));
        // The shared Person record is never deleted when a book drops it.
        $this->assertDatabaseHas('people', ['id' => $author, 'name' => 'Cleared Author']);
    }

    public function test_author_changes_are_isolated_from_translators_and_other_books(): void
    {
        $admin = $this->adminUser();
        $sharedAuthor = $this->catalogPerson('Shared Author');
        $translator = $this->catalogPerson('A Translator');
        $replacement = $this->catalogPerson('Replacement Author');
        $bookOne = $this->catalogBook(['title' => 'Book One', 'status' => 'draft']);
        $bookTwo = $this->catalogBook(['title' => 'Book Two', 'status' => 'draft']);
        $this->attachAuthor($bookOne, $sharedAuthor);
        $this->attachAuthor($bookTwo, $sharedAuthor);
        $this->attachTranslator($bookOne, $translator);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookOne, [
                'title' => 'Book One',
                'slug' => 'book-one',
                'status' => 'draft',
                'authors' => 'Replacement Author',
            ])
            ->assertRedirect(route('admin.books.show', $bookOne));

        $this->assertSame([$replacement], $this->authorIds($bookOne));

        // The translator link on the edited book is untouched.
        $this->assertDatabaseHas('book_person', ['book_id' => $bookOne, 'person_id' => $translator, 'role' => 'translator']);
        // The other book keeps the shared author and the Person record survives.
        $this->assertSame([$sharedAuthor], $this->authorIds($bookTwo));
        $this->assertDatabaseHas('people', ['id' => $sharedAuthor, 'name' => 'Shared Author']);
    }

    public function test_reordering_the_field_reorders_the_pivot_and_is_audited(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Reorder Authors', 'status' => 'draft']);
        $zed = $this->catalogPerson('Zed Author');
        $alpha = $this->catalogPerson('Alpha Author');
        $this->attachAuthor($bookId, $zed, 0);
        $this->attachAuthor($bookId, $alpha, 1);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Reorder Authors',
                'slug' => 'reorder-authors',
                'status' => 'draft',
                'authors' => 'Alpha Author, Zed Author',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertSame([$alpha, $zed], $this->authorIds($bookId));
        $this->assertDatabaseHas('audit_logs', ['action' => 'book.authors_updated', 'auditable_id' => $bookId]);
    }

    public function test_unchanged_author_order_does_not_rewrite_pivot_rows_even_when_other_fields_change(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Stable Authors', 'status' => 'draft']);
        $zed = $this->catalogPerson('Zed Author');
        $alpha = $this->catalogPerson('Alpha Author');
        // Deliberately non-sequential sort orders: an unrelated save must not
        // normalise or reorder them.
        $this->attachAuthor($bookId, $zed, 5);
        $this->attachAuthor($bookId, $alpha, 9);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Stable Authors renamed',
                'slug' => 'stable-authors',
                'status' => 'draft',
                'authors' => 'Zed Author, Alpha Author',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $rows = DB::table('book_person')
            ->where('book_id', $bookId)
            ->where('role', 'author')
            ->orderBy('sort_order')
            ->get(['person_id', 'sort_order']);

        $this->assertSame($zed, (int) $rows[0]->person_id);
        $this->assertSame(5, (int) $rows[0]->sort_order);
        $this->assertSame($alpha, (int) $rows[1]->person_id);
        $this->assertSame(9, (int) $rows[1]->sort_order);
        // Nothing actually changed for the authors, so no author audit is written.
        $this->assertDatabaseMissing('audit_logs', ['action' => 'book.authors_updated', 'auditable_id' => $bookId]);
    }

    public function test_the_books_own_person_is_preserved_even_when_another_person_shares_the_name(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Homonymous', 'status' => 'draft']);
        $mine = $this->catalogPerson('Jane Doe');
        $homonym = $this->catalogPerson('Jane Doe');
        $this->attachAuthor($bookId, $mine);

        // A fresh edit page must not treat the stored author as ambiguous.
        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            ->assertSee('value="Jane Doe"', false)
            ->assertDontSee('author_choice', false);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Homonymous',
                'slug' => 'homonymous',
                'status' => 'draft',
                'authors' => 'Jane Doe',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        // The already-assigned person wins; the unrelated homonym is untouched.
        $this->assertSame([$mine], $this->authorIds($bookId));
        $this->assertDatabaseMissing('book_person', ['person_id' => $homonym, 'role' => 'author']);
        $this->assertSame(2, DB::table('people')->where('name', 'Jane Doe')->count());
    }

    public function test_an_ambiguous_name_writes_nothing_and_returns_selectors(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Ambiguous', 'status' => 'draft']);
        $first = $this->catalogPerson('Dup Name');
        $second = $this->catalogPerson('Dup Name');
        $other = $this->catalogBook(['title' => 'First Book', 'status' => 'draft']);
        $this->attachAuthor($other, $second);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Ambiguous',
                'slug' => 'ambiguous',
                'status' => 'draft',
                'authors' => 'Dup Name',
            ])
            ->assertSessionHasErrors('authors')
            ->assertSessionHasInput('authors', 'Dup Name');

        // No partial writes: no author link and no brand-new person.
        $this->assertSame([], $this->authorIds($bookId));
        $this->assertSame(2, DB::table('people')->where('name', 'Dup Name')->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'book.authors_updated', 'auditable_id' => $bookId]);

        $response = $this->actingAs($admin)->get('/admin/books/'.$bookId.'/edit');
        $response->assertOk()
            ->assertSee('name="author_choice[0]"', false)
            ->assertSee('value="Dup Name"', false)
            ->assertSee('Person #'.$first)
            ->assertSee('Person #'.$second)
            // One candidate is linked to a book, the other is not.
            ->assertSee('1 book: First Book')
            ->assertSee('no linked books')
            ->assertSee(route('admin.authors.create'), false)
            // Nothing is auto-selected.
            ->assertDontSee('value="'.$first.'" selected', false)
            ->assertDontSee('value="'.$second.'" selected', false);
    }

    public function test_resolving_the_choice_on_the_second_save_assigns_the_chosen_person(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Resolve', 'status' => 'draft']);
        $first = $this->catalogPerson('Dup Name');
        $second = $this->catalogPerson('Dup Name');

        // First attempt is ambiguous and is rejected.
        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Resolve',
                'slug' => 'resolve',
                'status' => 'draft',
                'authors' => 'Dup Name',
            ])
            ->assertSessionHasErrors('authors');

        // Second attempt picks the second person explicitly.
        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Resolve',
                'slug' => 'resolve',
                'status' => 'draft',
                'authors' => 'Dup Name',
                'author_choice' => [0 => (string) $second],
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertSame([$second], $this->authorIds($bookId));
        $this->assertDatabaseMissing('book_person', ['book_id' => $bookId, 'person_id' => $first, 'role' => 'author']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'book.authors_updated', 'auditable_id' => $bookId]);
    }

    public function test_a_forged_author_choice_is_rejected_without_writing(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Forged', 'status' => 'draft']);
        $this->catalogPerson('Dup Name');
        $this->catalogPerson('Dup Name');
        $other = $this->catalogPerson('Someone Else');

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Forged',
                'slug' => 'forged',
                'status' => 'draft',
                'authors' => 'Dup Name',
                // A real person, but not one of the people named "Dup Name".
                'author_choice' => [0 => (string) $other],
            ])
            ->assertSessionHasErrors('authors');

        $this->assertSame([], $this->authorIds($bookId));
    }

    public function test_a_choice_for_one_name_is_not_carried_to_a_different_name_after_editing_the_text(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Stale', 'status' => 'draft']);
        $alpha = $this->catalogPerson('Alpha Name');
        $first = $this->catalogPerson('Dup Name');
        $this->catalogPerson('Dup Name');

        // The text now starts with "Alpha Name", but the stale choice still
        // points at a person named "Dup Name".
        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Stale',
                'slug' => 'stale',
                'status' => 'draft',
                'authors' => 'Alpha Name, Dup Name',
                'author_choice' => [0 => (string) $first],
            ])
            ->assertSessionHasErrors('authors');

        $this->assertSame([], $this->authorIds($bookId));
        $this->assertDatabaseMissing('book_person', ['book_id' => $bookId, 'person_id' => $alpha, 'role' => 'author']);
    }

    public function test_unrelated_values_and_still_valid_choices_survive_a_validation_error(): void
    {
        $admin = $this->adminUser();
        $takenSlug = 'taken-slug';
        $this->catalogBook(['title' => 'Taker', 'slug' => $takenSlug]);
        $bookId = $this->catalogBook(['title' => 'Preserve', 'status' => 'draft']);
        $this->catalogPerson('Dup Name');
        $chosen = $this->catalogPerson('Dup Name');

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Preserve renamed',
                'slug' => $takenSlug,
                'status' => 'draft',
                'keywords' => 'kept keyword',
                'authors' => 'Dup Name',
                'author_choice' => [0 => (string) $chosen],
            ])
            ->assertSessionHasErrors('slug')
            ->assertSessionHasInput('authors', 'Dup Name')
            ->assertSessionHasInput('keywords', 'kept keyword');

        // Book fields were not saved.
        $this->assertDatabaseHas('books', ['id' => $bookId, 'title' => 'Preserve']);
        // The chosen option stayed selected through the failed request.
        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            ->assertSee('value="Dup Name"', false)
            ->assertSee('value="'.$chosen.'" selected', false);
    }

    public function test_legacy_names_with_commas_round_trip_without_splitting(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Comma Names', 'status' => 'draft']);
        $smith = $this->catalogPerson('Smith, John');
        $persian = $this->catalogPerson("\u{0627}\u{062D}\u{0645}\u{062F}\u{060C} \u{0639}\u{0644}\u{06CC}");
        $this->attachAuthor($bookId, $smith, 0);
        $this->attachAuthor($bookId, $persian, 1);

        // The prefilled field quotes both names so the literal commas survive.
        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            ->assertSee('value="&quot;Smith, John&quot;, &quot;احمد، علی&quot;"', false);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Comma Names',
                'slug' => 'comma-names',
                'status' => 'draft',
                'authors' => '"Smith, John", "احمد، علی"',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        // Names were not split and no duplicate people were created.
        $this->assertSame([$smith, $persian], $this->authorIds($bookId));
        $this->assertSame(1, DB::table('people')->where('name', 'Smith, John')->count());
        $this->assertSame(1, DB::table('people')->where('name', 'احمد، علی')->count());
    }

    public function test_multiple_people_with_the_same_display_name_keep_all_links(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Twin Links', 'status' => 'draft']);
        $first = $this->catalogPerson('Same Name');
        $second = $this->catalogPerson('Same Name');
        $this->attachAuthor($bookId, $first, 0);
        $this->attachAuthor($bookId, $second, 1);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            ->assertSee('value="Same Name, Same Name"', false)
            ->assertDontSee('author_choice', false);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Twin Links',
                'slug' => 'twin-links',
                'status' => 'draft',
                'authors' => 'Same Name, Same Name',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        // Both distinct people stay linked, in the stored order.
        $this->assertSame([$first, $second], $this->authorIds($bookId));
        $this->assertSame(2, DB::table('people')->where('name', 'Same Name')->count());
    }

    public function test_non_admins_cannot_change_authors(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Restricted', 'status' => 'draft']);
        $author = $this->catalogPerson('Guarded Author');
        $this->attachAuthor($bookId, $author);

        $this->get('/admin/books/'.$bookId.'/edit')->assertRedirect(route('login'));

        $this->actingAs($member)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertForbidden();

        $this->actingAs($member)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Restricted',
                'slug' => 'restricted',
                'status' => 'draft',
                'authors' => '',
            ])
            ->assertForbidden();

        $this->assertSame([$author], $this->authorIds($bookId));
    }
}
