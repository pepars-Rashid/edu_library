<?php

namespace Tests\Feature;

use App\Enums\BorrowOrderStatus;

class ApiContractTest extends ApiTestCase
{
    public function test_success_responses_across_all_endpoint_groups_match_contract(): void
    {
        $user = $this->createUserWithDeposit(200);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Contract Book', 10, 5);
        $book2 = $this->makeBook('Contract Book B', 10, 5);
        $orderId = $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 1]])->json('order.order_id');

        $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->postJson('/api/signup', ['name' => 'New Reader', 'phone' => '0911223344', 'password' => 'password123']), 201);

        $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->postJson('/api/login', ['phone' => $user->phone, 'password' => 'password']), 200);

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/user'), 200);
        $this->assertApiContract($this->actingAsApi($user)->postJson('/api/logout'), 200);

        foreach (['/api/main', '/api/categories', '/api/search', '/api/details?book_id='.$book->id, '/api/favorite', '/api/orders', '/api/orders/read?order_id='.$orderId] as $uri) {
            $this->assertApiContract($this->actingAsApi($user)->getJson($uri), 200);
        }

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => $book->id]), 200);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/delete', ['book_id' => $book->id]), 200);
        $this->assertApiContract($this->createOrder($user, [['book_id' => $book->id, 'quantity' => 1]]), 201);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $book2->id, 'quantity' => 1]), 201);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-06-01']), 200);

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/books/read'), 200);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/categories/read'), 200);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/authors/read'), 200);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/users/read'), 200);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read'), 200);

        $createdBook = $this->actingAsApi($admin)->postJson('/api/books/write', [
            'name_ar' => 'كتاب عقد', 'name_en' => 'Contract Book 2',
            'description_ar' => 'وصف', 'description_en' => 'Description',
            'price' => 5, 'author_id' => $this->author->id, 'category_id' => $this->category->id,
        ]);
        $this->assertApiContract($createdBook, 201);
        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/books/update', [
            'book_id' => $createdBook->json('book.book_id'), 'is_active' => false,
        ]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/books/delete', ['book_id' => $createdBook->json('book.book_id')]), 200);

        $createdCategory = $this->actingAsApi($admin)->postJson('/api/categories/write', [
            'name_ar' => 'فئة', 'name_en' => 'Contract Category',
        ]);
        $this->assertApiContract($createdCategory, 201);
        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/categories/update', [
            'category_id' => $createdCategory->json('category.id'), 'name_en' => 'Renamed Category',
        ]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/categories/delete', ['category_id' => $createdCategory->json('category.id')]), 200);

        $createdAuthor = $this->actingAsApi($admin)->postJson('/api/authors/write', [
            'name_ar' => 'مؤلف', 'name_en' => 'Contract Author',
            'bio_ar' => 'سيرة', 'bio_en' => 'Bio',
        ]);
        $this->assertApiContract($createdAuthor, 201);
        $this->assertApiContract($this->actingAsApi($admin)->putJson('/api/authors/update', [
            'author_id' => $createdAuthor->json('author.id'), 'name_en' => 'Renamed Author',
        ]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/authors/delete', ['author_id' => $createdAuthor->json('author.id')]), 200);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 20]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Sending->value]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Received->value]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
    }

    public function test_error_status_codes_across_the_api_match_contract(): void
    {
        $user = $this->createUserWithDeposit(0);
        $otherUser = $this->createUserWithDeposit(0);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Error Book', 10, 1);

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/login', ['phone' => $user->phone, 'password' => 'wrong']), 401);

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/signup', ['name' => 'Bad', 'phone' => '123', 'password' => '123']), 422);

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/books/read'), 403);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders/read?order_id=999999'), 404);
        $this->assertApiContract($this->actingAsApi($user)->postJson('/api/main'), 405);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => $book->id]), 200);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => $book->id]), 409);

        $this->assertApiContract($this->createOrder($otherUser, [['book_id' => $book->id, 'quantity' => 2]]), 409);
        $this->assertApiContract($this->createOrder($otherUser, [['book_id' => $book->id, 'quantity' => 1]]), 422);

        $this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => $otherUser->id, 'amount' => 200])
            ->assertOk();
        $orderId = $this->createOrder($otherUser, [['book_id' => $book->id, 'quantity' => 1]])->json('order.order_id');

        $this->assertApiContract($this->actingAsApi($user)
            ->getJson('/api/orders/read?order_id='.$orderId), 403);

        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Received->value]), 400);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/books/delete', ['book_id' => $book->id]), 409);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/users/recharge', ['user_id' => 999999, 'amount' => 10]), 404);
    }

    public function test_unknown_api_routes_and_unsupported_methods_return_json_contract(): void
    {
        $user = $this->createUserWithDeposit();

        $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->getJson('/api/nonexistent-endpoint'), 404, 'en');
        $this->assertApiContract($this->withHeaders($this->apiHeaders('ar'))
            ->getJson('/api/nonexistent-endpoint'), 404, 'ar');

        foreach ([['POST', '/api/main'], ['DELETE', '/api/orders'], ['PATCH', '/api/user']] as [$method, $uri]) {
            $this->assertApiContract($this->actingAsApi($user, 'en')->json($method, $uri), 405, 'en');
        }
    }

    public function test_all_protected_routes_reject_unauthenticated_requests_with_401(): void
    {
        $book = $this->makeBook('Protected Book', 10, 1);
        $user = $this->createUserWithDeposit(100);
        $orderId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');
        $this->app['auth']->forgetGuards();

        $routes = [
            ['GET', '/api/user'],
            ['POST', '/api/logout'],
            ['GET', '/api/main'],
            ['GET', '/api/categories'],
            ['GET', '/api/search'],
            ['GET', '/api/details?book_id='.$book->id],
            ['GET', '/api/favorite'],
            ['POST', '/api/favorite/add'],
            ['POST', '/api/favorite/delete'],
            ['GET', '/api/orders'],
            ['GET', '/api/orders/read?order_id='.$orderId],
            ['POST', '/api/orders/add'],
            ['POST', '/api/orders/items/add'],
            ['PUT', '/api/orders/update'],
            ['POST', '/api/orders/update'],
            ['GET', '/api/books/read'],
            ['POST', '/api/books/write'],
            ['PUT', '/api/books/update'],
            ['POST', '/api/books/delete'],
            ['GET', '/api/categories/read'],
            ['POST', '/api/categories/write'],
            ['PUT', '/api/categories/update'],
            ['POST', '/api/categories/delete'],
            ['GET', '/api/authors/read'],
            ['POST', '/api/authors/write'],
            ['PUT', '/api/authors/update'],
            ['POST', '/api/authors/delete'],
            ['GET', '/api/users/read'],
            ['POST', '/api/users/recharge'],
            ['GET', '/api/admin/orders/read'],
            ['POST', '/api/orders/complete'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))->json($method, $uri), 401, 'en');
        }
    }

    public function test_every_admin_only_route_rejects_regular_users_with_403(): void
    {
        $user = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Admin Guard Book', 10, 2);
        $orderId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');

        $routes = [
            ['GET', '/api/books/read'],
            ['POST', '/api/books/write'],
            ['PUT', '/api/books/update'],
            ['POST', '/api/books/delete'],
            ['GET', '/api/categories/read'],
            ['POST', '/api/categories/write'],
            ['PUT', '/api/categories/update'],
            ['POST', '/api/categories/delete'],
            ['GET', '/api/authors/read'],
            ['POST', '/api/authors/write'],
            ['PUT', '/api/authors/update'],
            ['POST', '/api/authors/delete'],
            ['GET', '/api/users/read'],
            ['POST', '/api/users/recharge'],
            ['GET', '/api/admin/orders/read'],
            ['POST', '/api/orders/complete'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->assertApiContract($this->actingAsApi($user, 'ar')->json($method, $uri), 403, 'ar');
        }

        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2]), 403);
    }

    public function test_language_is_header_only_and_controls_localized_content(): void
    {
        $user = $this->createUserWithDeposit(50);
        $book = $this->makeBook('Language Book', 10, 1);

        $en = $this->actingAsApi($user, 'en')->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($en, 200, 'en');
        $this->assertSame('Language Book', $en->json('book.name'));
        $this->assertSame('Novels', $en->json('book.category.name'));
        $this->assertSame('Author', $en->json('book.author.name'));
        $this->assertArrayHasKey('description', $en->json('book'));

        $ar = $this->actingAsApi($user, 'ar')->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($ar, 200, 'ar');
        $this->assertSame('Language Book AR', $ar->json('book.name'));
        $this->assertSame('Novels AR', $ar->json('book.category.name'));
        $this->assertSame('Author AR', $ar->json('book.author.name'));

        $this->flushHeaders();
        $langHeader = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'lang' => 'en', 'Accept-Language' => ''])
            ->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($langHeader, 200, 'en');
        $this->assertSame('Language Book', $langHeader->json('book.name'));

        $this->flushHeaders();
        $default = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => ''])
            ->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($default, 200, 'ar');
        $this->assertSame('Language Book AR', $default->json('book.name'));

        $this->flushHeaders();
        $unsupported = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'fr'])
            ->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($unsupported, 200, 'ar');
        $this->assertSame('Language Book AR', $unsupported->json('book.name'));

        $this->flushHeaders();
        $quality = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en-US,ar;q=0.9'])
            ->getJson('/api/details?book_id='.$book->id);
        $this->assertApiContract($quality, 200, 'en');
        $this->assertSame('Language Book', $quality->json('book.name'));

        foreach (['en', 'ar'] as $language) {
            $error = $this->withHeaders(['Accept' => 'application/json', 'Accept-Language' => $language])
                ->getJson('/api/unknown-route');
            $this->assertApiContract($error, 404, $language);
        }
    }
}
