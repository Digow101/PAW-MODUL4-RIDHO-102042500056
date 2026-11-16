<?php

namespace Tests\Feature;

use App\Models\Buku;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Modul4FeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $mahasiswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Perpustakaan',
            'email' => 'admin@telkomlibrary.ac.id',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
        ]);

        $this->mahasiswa = User::create([
            'name' => 'Rio Mahasiswa',
            'email' => 'mahasiswa@telkomlibrary.ac.id',
            'password' => Hash::make('mahasiswa123'),
            'role' => 'mahasiswa',
        ]);
    }

    /**
     * Test 1: RoleMiddleware Authorization
     */
    public function test_mahasiswa_cannot_access_admin_buku_page(): void
    {
        $response = $this->actingAs($this->mahasiswa)->get('/buku');

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error', 'Akses ditolak! Anda tidak memiliki izin untuk mengakses halaman tersebut.');
    }

    public function test_mahasiswa_cannot_access_admin_dashboard(): void
    {
        $response = $this->actingAs($this->mahasiswa)->get('/dashboard');

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error', 'Akses ditolak! Anda tidak memiliki izin untuk mengakses halaman tersebut.');
    }

    public function test_admin_can_access_admin_buku_page(): void
    {
        $response = $this->actingAs($this->admin)->get('/buku');

        $response->assertStatus(200);
    }

    /**
     * Test 2: Book Cover Upload, Update, and Delete
     */
    public function test_admin_can_create_book_with_cover(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('cover_test.jpg');

        $response = $this->actingAs($this->admin)->post('/buku', [
            'judul' => 'Belajar Laravel Lanjutan',
            'penulis' => 'Penulis Telkom',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2024,
            'stok' => 5,
            'cover' => $file,
        ]);

        $response->assertRedirect('/buku');
        $this->assertDatabaseHas('buku', [
            'judul' => 'Belajar Laravel Lanjutan',
        ]);

        $buku = Buku::where('judul', 'Belajar Laravel Lanjutan')->first();
        $this->assertNotNull($buku->cover);
        Storage::disk('public')->assertExists($buku->cover);
    }

    public function test_updating_book_cover_deletes_old_file(): void
    {
        Storage::fake('public');

        $oldFile = UploadedFile::fake()->image('old_cover.jpg');
        $oldPath = $oldFile->store('buku', 'public');

        $buku = Buku::create([
            'judul' => 'Buku Lama',
            'penulis' => 'Penulis',
            'penerbit' => 'Penerbit',
            'tahun_terbit' => 2023,
            'stok' => 3,
            'cover' => $oldPath,
        ]);

        Storage::disk('public')->assertExists($oldPath);

        $newFile = UploadedFile::fake()->image('new_cover.png');

        $response = $this->actingAs($this->admin)->put("/buku/{$buku->id}", [
            'judul' => 'Buku Lama Diperbarui',
            'penulis' => 'Penulis',
            'penerbit' => 'Penerbit',
            'tahun_terbit' => 2023,
            'stok' => 3,
            'cover' => $newFile,
        ]);

        $response->assertRedirect('/buku');
        Storage::disk('public')->assertMissing($oldPath);

        $bukuFresh = $buku->fresh();
        Storage::disk('public')->assertExists($bukuFresh->cover);
    }

    public function test_deleting_book_deletes_cover_file(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('cover_to_delete.jpg');
        $path = $file->store('buku', 'public');

        $buku = Buku::create([
            'judul' => 'Buku Hapus',
            'penulis' => 'Penulis',
            'penerbit' => 'Penerbit',
            'tahun_terbit' => 2023,
            'stok' => 3,
            'cover' => $path,
        ]);

        Storage::disk('public')->assertExists($path);

        $response = $this->actingAs($this->admin)->delete("/buku/{$buku->id}");

        $response->assertRedirect('/buku');
        $this->assertDatabaseMissing('buku', ['id' => $buku->id]);
        Storage::disk('public')->assertMissing($path);
    }

    /**
     * Test 3: Public Catalog Search & Filter
     */
    public function test_public_catalog_can_search_and_filter(): void
    {
        Buku::create([
            'judul' => 'Pemrograman Python',
            'penulis' => 'Guido van Rossum',
            'penerbit' => 'O\'Reilly',
            'tahun_terbit' => 2021,
            'stok' => 5,
        ]);

        Buku::create([
            'judul' => 'Desain Antarmuka Web',
            'penulis' => 'Steve Krug',
            'penerbit' => 'New Riders',
            'tahun_terbit' => 2014,
            'stok' => 0,
        ]);

        // Search test
        $response = $this->get('/?search=Python');
        $response->assertStatus(200);
        $response->assertSee('Pemrograman Python');
        $response->assertDontSee('Desain Antarmuka Web');

        // Status filter test (tersedia)
        $responseTersedia = $this->get('/?status=tersedia');
        $responseTersedia->assertStatus(200);
        $responseTersedia->assertSee('Pemrograman Python');
        $responseTersedia->assertDontSee('Desain Antarmuka Web');

        // Status filter test (habis)
        $responseHabis = $this->get('/?status=habis');
        $responseHabis->assertStatus(200);
        $responseHabis->assertSee('Desain Antarmuka Web');
        $responseHabis->assertDontSee('Pemrograman Python');
    }

    public function test_public_book_detail(): void
    {
        $buku = Buku::create([
            'judul' => 'Laravel Mastery',
            'penulis' => 'Taylor Otwell',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2023,
            'stok' => 10,
        ]);

        $response = $this->get("/katalog/{$buku->id}");
        $response->assertStatus(200);
        $response->assertSee('Laravel Mastery');
        $response->assertSee('Taylor Otwell');
    }
}
