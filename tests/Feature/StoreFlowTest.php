<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Illuminate\Http\UploadedFile;

class StoreFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = 'client', int $balance = 5000): User
    {
        $user = new User();
        $user->setName('Test User '.uniqid());
        $user->setEmail(uniqid().'@example.com');
        $user->setPassword(Hash::make('password123'));
        $user->setRole($role);
        $user->setBalance($balance);
        $user->save();

        return $user;
    }

    private function createProduct(string $name = 'Laptop', int $price = 1000): Product
    {
        $product = new Product();
        $product->setName($name);
        $product->setDescription('Description for '.$name);
        $product->setPrice($price);
        $product->setImage('game.png');
        $product->save();

        return $product;
    }

    public function test_guest_and_client_cannot_access_admin_panel(): void
    {
        $this->get('/admin')->assertRedirect(route('home.index'));

        $client = $this->createUser('client', 5000);
        $this->actingAs($client)
            ->get('/admin')
            ->assertRedirect(route('home.index'));
    }

    public function test_admin_can_access_admin_panel(): void
    {
        $admin = $this->createUser('admin', 5000);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertStatus(200);
    }

    public function test_authenticated_user_can_complete_purchase_and_balance_is_deducted(): void
    {
        $client = $this->createUser('client', 5000);
        $product = $this->createProduct('TV', 1000);

        $this->actingAs($client)
            ->withSession(['products' => [$product->getId() => 2]])
            ->get(route('cart.purchase'))
            ->assertStatus(200)
            ->assertSee('Purchase Completed');

        $this->assertDatabaseHas('orders', [
            'user_id' => $client->getId(),
            'total' => 2000,
        ]);

        $this->assertDatabaseHas('items', [
            'product_id' => $product->getId(),
            'quantity' => 2,
            'price' => 1000,
        ]);

        $this->assertEquals(3000, $client->fresh()->getBalance());
    }

    public function test_purchase_fails_when_user_has_insufficient_balance(): void
    {
        $client = $this->createUser('client', 500);
        $product = $this->createProduct('iPhone', 999);

        $this->actingAs($client)
            ->withSession(['products' => [$product->getId() => 1]])
            ->get(route('cart.purchase'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
        $this->assertEquals(500, $client->fresh()->getBalance());
    }

    public function test_api_returns_paginated_products_and_single_product(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->createProduct("Product {$i}", 100 * $i);
        }

        $this->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'description', 'price', 'image'],
                ],
                'links',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $firstProduct = Product::first();

        $this->getJson('/api/products/'.$firstProduct->getId())
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $firstProduct->getId(),
                    'name' => 'PRODUCT 1',
                    'price' => 100,
                ],

            ]);
    }

        public function test_admin_can_create_product_with_image(): void
    {
        Storage::fake('public');
        $admin = $this->createUser('admin', 5000);
        $image = UploadedFile::fake()->image('console.png');

        $this->actingAs($admin)
            ->post(route('admin.product.store'), [
                'name' => 'PlayStation 5',
                'description' => 'Next-gen gaming console',
                'price' => 599,
                'image' => $image,
            ])
            ->assertRedirect();

        $product = Product::first();
        $this->assertNotNull($product);
        $this->assertEquals('PLAYSTATION 5', $product->getName());
        $this->assertEquals(599, $product->getPrice());
        $this->assertEquals($product->getId().'.png', $product->getImage());

        Storage::disk('public')->assertExists($product->getId().'.png');
    }

    public function test_admin_can_edit_and_update_product(): void
    {
        Storage::fake('public');
        $admin = $this->createUser('admin', 5000);
        $product = $this->createProduct('Old Monitor', 200);
        $newImage = UploadedFile::fake()->image('monitor.jpg');

        $this->actingAs($admin)
            ->get(route('admin.product.edit', ['id' => $product->getId()]))
            ->assertStatus(200)
            ->assertSee('OLD MONITOR');

        $this->actingAs($admin)
            ->put(route('admin.product.update', ['id' => $product->getId()]), [
                'name' => '4K Gaming Monitor',
                'description' => 'Updated 144Hz monitor',
                'price' => 450,
                'image' => $newImage,
            ])
            ->assertRedirect(route('admin.product.index'));

        $updated = $product->fresh();
        $this->assertEquals('4K GAMING MONITOR', $updated->getName());
        $this->assertEquals('Updated 144Hz monitor', $updated->getDescription());
        $this->assertEquals(450, $updated->getPrice());
        $this->assertEquals($product->getId().'.jpg', $updated->getImage());

        Storage::disk('public')->assertExists($product->getId().'.jpg');
    }

    public function test_admin_can_delete_product(): void
    {
        $admin = $this->createUser('admin', 5000);
        $product = $this->createProduct('Temporary Item', 50);

        $this->actingAs($admin)
            ->delete(route('admin.product.delete', ['id' => $product->getId()]))
            ->assertRedirect();

        $this->assertDatabaseMissing('products', [
            'id' => $product->getId(),
        ]);
    }
}
