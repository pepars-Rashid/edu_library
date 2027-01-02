<?php

namespace Tests\Feature;

use App\Models\User;

class AdminCrudTest extends ApiTestCase
{
    public function test_admin_books_read_filters_and_quantity_fields(): void
    {
        $admin = $this->createAdmin();
        $available = $this->makeBook('Available Novel', 10, 4);
        $outOfStock = $this->makeBook('Sold Out Novel', 20, 0);
        $inactive = $this->makeBook('Disabled Novel', 30, 2, false);

        $all = $this->assertApiContract($this->actingAsApi($admin, 'en')->getJson('/api/books/read'), 200, 'en')
            ->assertJsonCount(3, 'books')->json('books');
        $this->assertEqualsCanonicalizing(
            [$available->id, $outOfStock->id, $inactive->id],
            array_column($all, 'book_id')
        );
        $this->assertArrayNotHasKey('quantity', $all[0]);
        $this->assertArrayHasKey('active_quantity', $all[0]);
        $this->assertArrayHasKey('borrowed_quantity', $all[0]);

        $this->actingAsApi($admin)->getJson('/api/books/read?search=Available')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $available->id);

        $this->actingAsApi($admin)->getJson('/api/books/read?search=Disabled')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $inactive->id);

        $this->actingAsApi($admin)->getJson('/api/books/read?is_active=0')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $inactive->id);

        $this->actingAsApi($admin)->getJson('/api/books/read?available_only=1')
            ->assertOk()->assertJsonCount(2, 'books');

        $this->actingAsApi($admin)->getJson('/api/books/read?is_active=1&available_only=1')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $available->id);
    }

    public function test_admin_book_create_validation_and_defaults(): void
    {
        $admin = $this->createAdmin();
        $payload = [
            'name_ar' => 'كتاب جديد',
            'name_en' => 'New Book',
            'description_ar' => 'وصف جديد',
            'description_en' => 'New description',
            'price' => 19.99,
            'author_id' => $this->author->id,
            'category_id' => $this->category->id,
        ];

        $created = $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/books/write', $payload), 201)
            ->assertJsonPath('book.active_quantity', 1)
            ->assertJsonPath('book.borrowed_quantity', 0)
            ->assertJsonPath('book.is_active', true)
            ->assertJsonPath('book.price', 19.99)
            ->json('book');
        $this->assertArrayNotHasKey('quantity', $created);

        $badPayloads = [
            array_merge($payload, ['name_en' => str_repeat('x', 201)]),
            array_merge($payload, ['description_en' => str_repeat('x', 1001)]),
            array_merge($payload, ['price' => -1]),
            array_merge($payload, ['active_quantity' => -1]),
            array_merge($payload, ['active_quantity' => 501]),
            array_merge($payload, ['author_id' => 999999]),
            array_merge($payload, ['category_id' => 999999]),
            array_diff_key($payload, ['name_en' => '']),
        ];

        foreach ($badPayloads as $bad) {
            $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/books/write', $bad), 422);
        }
    }

    public function test_admin_book_update_preserves_borrowed_quantity_and_delete_guards_history(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Borrowed History Book', 10, 3);
        $unused = $this->makeBook('Unused Book', 10, 2);

        $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 2]])->assertCreated();
        $this->assertEquals(1, $book->fresh()->active_quantity);
        $this->assertEquals(2, $book->fresh()->borrowed_quantity);

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/books/update', [
            'book_id' => $book->id,
            'active_quantity' => 7,
            'name_en' => 'Renamed History Book',
        ]), 200)
            ->assertJsonPath('book.active_quantity', 7)
            ->assertJsonPath('book.borrowed_quantity', 2)
            ->assertJsonPath('book.name_en', 'Renamed History Book');

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/books/update', [
            'book_id' => $book->id,
            'active_quantity' => -1,
        ]), 422);

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/books/update', [
            'book_id' => 999999,
            'is_active' => false,
        ]), 422);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/books/delete', ['book_id' => $book->id]), 409);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/books/delete', ['book_id' => $unused->id]), 200);
        $this->assertDatabaseMissing('books', ['id' => $unused->id]);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/books/delete', ['book_id' => 999999]), 422);
    }

    public function test_admin_categories_crud_and_length_limits(): void
    {
        $admin = $this->createAdmin();

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/categories/read?search=Nov'), 200)
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.id', $this->category->id);

        $book = $this->makeBook('Category History Book', 10, 1);

        $created = $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/categories/write', [
            'name_ar' => 'فئة جديدة', 'name_en' => 'Fresh Category', 'is_active' => true,
        ]), 201)->json('category');

        foreach ([str_repeat('a', 21), ''] as $tooLongName) {
            $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/categories/write', [
                'name_ar' => 'اسم', 'name_en' => $tooLongName,
            ]), 422);
        }

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/categories/update', [
            'category_id' => $created['id'], 'name_en' => str_repeat('b', 21),
        ]), 422);

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/categories/update', [
            'category_id' => $created['id'], 'name_en' => 'Updated Category', 'is_active' => false,
        ]), 200)->assertJsonPath('category.name_en', 'Updated Category')
            ->assertJsonPath('category.is_active', false);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/categories/delete', ['category_id' => $book->category_id]), 409);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/categories/delete', ['category_id' => $created['id']]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/categories/delete', ['category_id' => 999999]), 422);
    }

    public function test_admin_authors_crud_and_length_limits(): void
    {
        $admin = $this->createAdmin();

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/authors/read?search=Auth'), 200)
            ->assertJsonCount(1, 'authors')
            ->assertJsonPath('authors.0.id', $this->author->id);

        $book = $this->makeBook('Author History Book', 10, 1);

        $created = $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/authors/write', [
            'name_ar' => 'مؤلف جديد', 'name_en' => 'Fresh Author',
            'bio_ar' => 'سيرة جديدة', 'bio_en' => 'Fresh bio',
        ]), 201)->json('author');

        $authorPayload = [
            'name_ar' => 'اسم', 'name_en' => 'Valid', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio',
        ];
        $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/authors/write',
            array_merge($authorPayload, ['name_en' => str_repeat('a', 51)])), 422);
        $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/authors/write',
            array_merge($authorPayload, ['name_ar' => str_repeat('ا', 51)])), 422);
        $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/authors/write',
            array_merge($authorPayload, ['bio_en' => str_repeat('x', 1001)])), 422);
        $this->assertApiContract($this->actingAsApi($admin)->postJson('/api/authors/write',
            array_merge($authorPayload, ['bio_ar' => str_repeat('ا', 1001)])), 422);

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/authors/update', [
            'author_id' => $created['id'], 'name_en' => str_repeat('a', 51),
        ]), 422);

        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/authors/update', [
            'author_id' => $created['id'], 'name_en' => 'Updated Author', 'bio_en' => 'Updated bio',
        ]), 200)->assertJsonPath('author.name_en', 'Updated Author');

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/authors/delete', ['author_id' => $book->author_id]), 409);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/authors/delete', ['author_id' => $created['id']]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/authors/delete', ['author_id' => 999999]), 422);
    }

    public function test_admin_users_read_filters_and_role_validation(): void
    {
        $admin = $this->createAdmin(['name' => 'Admin One', 'phone' => '0900000001']);
        $userA = $this->createUserWithDeposit(15, ['name' => 'Ahmad Reader', 'phone' => '0900000010']);
        $this->createUserWithDeposit(0, ['name' => 'Sara Reader', 'phone' => '0900000011']);

        $this->assertApiContract($this->actingAsApi($admin, 'en')->getJson('/api/users/read'), 200, 'en')
            ->assertJsonCount(3, 'users')
            ->assertJsonPath('users.0.role_name', 'admin')
            ->assertJsonPath('users.0.deposit', null);

        $this->actingAsApi($admin)->getJson('/api/users/read?role=1')
            ->assertOk()->assertJsonCount(2, 'users');
        $this->actingAsApi($admin)->getJson('/api/users/read?role=2')
            ->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.user_id', $admin->id);

        $this->actingAsApi($admin)->getJson('/api/users/read?search=Ahmad')
            ->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.user_id', $userA->id);

        $this->actingAsApi($admin)->getJson('/api/users/read?search=0900000011')
            ->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.phone', '0900000011');

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/users/read?role=3'), 422);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/users/read?role=abc'), 422);
    }

    public function test_deposit_recharge_decimal_accuracy_and_all_rejection_rules(): void
    {
        $admin = $this->createAdmin(['phone' => '0900000001']);
        $user = $this->createUserWithDeposit(0, ['phone' => '0900000010']);
        $otherAdmin = $this->createAdmin(['phone' => '0900000002']);

        $this->assertApiContract($this->actingAsApi($admin, 'en')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 10.25]), 200, 'en')
            ->assertJsonPath('user.deposit', 10.25)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.added_amount', 10.25);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 0.75]), 200)
            ->assertJsonPath('user.deposit', 11)
            ->assertJsonPath('user.added_amount', 0.75);
        $this->assertEquals(11.0, (float) $user->fresh()->deposit);

        foreach ([0, -10, 'abc'] as $amount) {
            $this->assertApiContract($this->actingAsApi($admin)
                ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => $amount]), 422);
        }
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => $user->id]), 422);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => $otherAdmin->id, 'amount' => 100]), 422)
            ->assertJsonValidationErrors('user_id');
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => 999999, 'amount' => 100]), 404);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 100]), 403);

        $otherAdmin->deposit = 500;
        $otherAdmin->save();
        $this->assertNull($otherAdmin->fresh()->deposit);
        $this->assertNull(User::find($admin->id)->deposit);
        $this->assertEquals(11.0, (float) $user->fresh()->deposit);
    }
}
