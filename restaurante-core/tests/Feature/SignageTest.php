<?php

namespace Tests\Feature;

use App\Actions\Restaurant\ManageInstallation;
use App\Actions\Signage\Signage;
use App\Models\Category;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\TvMedia;
use App\Models\TvPlaylist;
use App\Models\TvPublication;
use App\Models\TvScreen;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

class SignageTest extends FoundationTestCase
{
    private User $admin;

    private Device $tv1;

    private Device $tv2;

    /** @var array<string, string> TV code => credential */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->user('admin');
        foreach (['TV01' => 'TV da entrada', 'TV02' => 'TV do salão'] as $code => $name) {
            $this->tokens[$code] = bin2hex(random_bytes(32));
            $this->{$code === 'TV01' ? 'tv1' : 'tv2'} = Device::create(['establishment_id' => $this->establishment->id, 'code' => $code, 'name' => $name,
                'kind' => 'TV', 'active' => true, 'credential_hash' => hash('sha256', $this->tokens[$code])]);
        }
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'PRA', 'name' => 'Pratos']);
        $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Matapa com caranguejo',
            'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '450', 'valid_from' => now()->subMinute()]);
    }

    public function test_each_tv_keeps_its_complete_publication_until_a_new_complete_one(): void
    {
        $image = $this->upload('Promoção', UploadedFile::fake()->createWithContent('promo.jpg', $this->png(1920, 1080)));
        $video = $this->upload('Vídeo da casa', UploadedFile::fake()->createWithContent('casa.mp4', $this->mp4()));
        $this->assertSame(['image', 'video'], [$image->type, $video->type]);
        Storage::disk('local')->assertExists($image->path());

        $entrance = $this->playlist('Entrada');
        $this->signedIn($this->admin)->post(route('adm.tvs.items.store', $entrance->id), ['version' => 1, 'type' => 'image', 'media_id' => $image->id, 'duration_seconds' => 8])->assertRedirect();
        $this->post(route('adm.tvs.items.store', $entrance->id), ['version' => 2, 'type' => 'menu', 'duration_seconds' => 20])->assertRedirect();
        $hall = $this->playlist('Salão');
        $this->post(route('adm.tvs.items.store', $hall->id), ['version' => 1, 'type' => 'video', 'media_id' => $video->id])->assertRedirect();
        $this->configure($this->tv1, $entrance);
        $this->configure($this->tv2, $hall);
        $this->publish($this->tv1)->assertSessionHas('status');
        $this->publish($this->tv2)->assertSessionHas('status');

        $first = $this->manifest('TV01')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame(1, $first['publication']['number']);
        $this->assertSame([$image->checksum], array_column($first['publication']['assets'], 'checksum'));
        $this->assertSame('450,00 MZN', $first['menu']['categories'][0]['products'][0]['price']);
        $this->assertSame([$video->checksum], array_column($this->manifest('TV02')->json('publication.assets'), 'checksum'));
        $this->assertNull($this->manifest('TV02')->json('menu'));

        // The player reports what it plays; that report is the TV's signal in the ADM.
        $this->manifest('TV01', '?a=1&m='.$first['menu']['hash'])->assertOk();
        $screen = TvScreen::where('device_id', $this->tv1->id)->first();
        $this->assertSame([1, $first['menu']['hash']], [$screen->acknowledged_number, $screen->acknowledged_menu]);
        $this->assertTrue($screen->online());
        $this->signedIn($this->admin)->get(route('adm.tvs.index'))->assertOk()->assertSee('Ligada')->assertSee('a TV confirmou que a passa')
            ->assertSee('A TV ainda não confirmou nenhuma publicação');
        $this->get(route('adm.tvs.playlists.show', $entrance->id))->assertOk()->assertSee('Usada por: TV01');
        $this->get(route('adm.tvs.media'))->assertOk()->assertSee('Promoção');
        $this->get(route('adm.tvs.preview', $this->tv1->id))->assertOk()->assertSee('Pré-visualização');
        $this->get(route('adm.tvs.preview.manifest', $this->tv1->id))->assertOk()->assertJsonPath('publication.assets.0.url', '/adm/tvs/conteudos/'.$image->id);

        // Files: only those of the TV's own publication.
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', $image->checksum))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', $video->checksum))->assertNotFound();

        // Editing TV01's playlist changes nothing on either TV before it is published (AC-13).
        $this->flushSession();
        $this->signedIn($this->admin)->post(route('adm.tvs.items.store', $entrance->id), ['version' => 3, 'type' => 'video', 'media_id' => $video->id])->assertRedirect();
        $this->assertSame($first['publication']['checksum'], $this->manifest('TV01')->json('publication.checksum'));

        // A file missing on the server blocks the publication: TV01 keeps its previous one whole (TS-54).
        Storage::disk('local')->delete($video->path());
        $this->flushSession();
        $this->publish($this->tv1)->assertSessionHasErrors('publish');
        $this->assertSame(1, $this->manifest('TV01')->json('publication.number'));
        $this->assertSame(1, TvPublication::where('device_id', $this->tv1->id)->count());

        Storage::disk('local')->put($video->path(), $this->mp4());
        $this->flushSession();
        $this->publish($this->tv1)->assertSessionHas('status');
        $second = $this->manifest('TV01')->json('publication');
        $this->assertSame(2, $second['number']);
        $this->assertCount(2, $second['assets']);
        $this->assertSame('replaced', TvPublication::where('device_id', $this->tv1->id)->where('number', 1)->value('state'));
        $this->assertSame(1, $this->manifest('TV02')->json('publication.number'));

        // Publication 3 drops the image. While TV01 still says it plays 1, it can fetch that file again (TS-54 without HTTPS).
        $this->flushSession();
        $item = $entrance->items()->where('type', 'image')->firstOrFail();
        $this->signedIn($this->admin)->delete(route('adm.tvs.items.destroy', [$entrance->id, $item->id]), ['version' => 4])->assertRedirect();
        $this->publish($this->tv1)->assertSessionHas('status');
        $this->assertSame(3, $this->manifest('TV01')->json('publication.number'));
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', $image->checksum))->assertOk();
        $this->manifest('TV01', '?a=3')->assertOk();
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', $image->checksum))->assertNotFound();

        // A price change reaches the menu without a new publication.
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => Product::first()->id, 'version' => 2, 'unit_price' => '480', 'valid_from' => now()->subSecond()]);
        cache()->flush();
        $this->assertSame('480,00 MZN', $this->manifest('TV01')->json('menu.categories.0.products.0.price'));
    }

    public function test_tv_credential_opens_only_the_player_and_revocation_cuts_it(): void
    {
        $this->post(route('tv.activate'), ['tv_secret' => str_repeat('a', 64)])->assertSessionHasErrors('tv_secret');
        $this->post(route('tv.activate'), ['tv_secret' => $this->tokens['TV01']])->assertRedirect(route('tv.player'))->assertCookie(Signage::COOKIE);

        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.player'))->assertOk()->assertSee('TV da entrada');
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.manifest'))->assertOk()->assertJsonPath('publication', null);
        // The TV's credential is not a staff account (TS-55).
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('adm.tvs.index'))->assertRedirect(route('login'));
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('adm.index'))->assertRedirect(route('login'));
        $this->withHeader('Authorization', 'Bearer '.$this->tokens['TV01'])->get(route('adm.tvs.index'))->assertRedirect(route('login'));
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.sw'))->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');

        app(ManageInstallation::class)->credential($this->admin, $this->tv1->id, 'revoke', ['version' => $this->tv1->fresh()->version, 'reason' => 'TV roubada no ensaio']);
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.manifest'))->assertUnauthorized();
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', str_repeat('b', 64)))->assertUnauthorized();
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.player'))->assertRedirect(route('tv.start'));
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.start'))->assertOk()->assertSee('deixou de ser válida');
        // The other TV is not affected, and a POS credential is not a TV credential.
        $this->withCookie(Signage::COOKIE, $this->tokens['TV02'])->get(route('tv.manifest'))->assertOk();
        $pos = bin2hex(random_bytes(32));
        Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'Caixa', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', $pos)]);
        $this->withCookie(Signage::COOKIE, $pos)->get(route('tv.manifest'))->assertUnauthorized();
    }

    public function test_library_and_schedule_refuse_invalid_content(): void
    {
        $this->signedIn($this->user())->get(route('adm.tvs.index'))->assertForbidden();
        $this->flushSession();

        $this->signedIn($this->admin)->post(route('adm.tvs.media.upload'), ['title' => 'Falsa', 'file' => UploadedFile::fake()->createWithContent('falsa.jpg', '<?php echo 1;')])
            ->assertSessionHasErrors(['file' => 'Tipo de ficheiro não aceite. Use imagens JPG, PNG ou WebP e vídeos MP4 ou WebM.']);
        $this->assertSame(0, TvMedia::count());
        $image = $this->upload('Promoção', UploadedFile::fake()->createWithContent('promo.png', $this->png(800, 600)));
        $this->post(route('adm.tvs.media.upload'), ['title' => 'Repetida', 'file' => UploadedFile::fake()->createWithContent('outra.png', Storage::disk('local')->get($image->path()))])
            ->assertSessionHasErrors('file');

        $lunch = $this->playlist('Almoço');
        $this->post(route('adm.tvs.items.store', $lunch->id), ['version' => 1, 'type' => 'image', 'media_id' => $image->id, 'duration_seconds' => 1])->assertSessionHasErrors('duration_seconds');
        $this->post(route('adm.tvs.items.store', $lunch->id), ['version' => 1, 'type' => 'image', 'media_id' => $image->id])->assertRedirect();
        $this->post(route('adm.tvs.items.store', $lunch->id), ['version' => 1, 'type' => 'menu'])->assertStatus(409);

        $slot = fn (string $start, string $end, int $version) => $this->post(route('adm.tvs.slots.store', $this->tv1->id), ['version' => $version, 'playlist_id' => $lunch->id, 'start' => $start, 'end' => $end]);
        $slot('11:00', '15:00', 0)->assertSessionHas('status');
        $slot('14:00', '16:00', 1)->assertSessionHasErrors('start');
        $slot('16:00', '15:00', 1)->assertSessionHasErrors('end');
        $slot('15:00', '24:00', 1)->assertSessionHas('status');

        // Without a default playlist nothing can be published; a stale page cannot publish either.
        $this->publish($this->tv1)->assertSessionHasErrors('publish');
        $this->configure($this->tv1, $lunch, 2);
        $this->post(route('adm.tvs.publish', $this->tv1->id), ['checksum' => str_repeat('0', 64)])->assertStatus(409);
        $this->publish($this->tv1)->assertSessionHas('status');
        $slots = $this->manifest('TV01')->json('publication.slots');
        $this->assertSame([[660, 900], [900, 1440]], array_map(fn (array $slot) => [$slot['start'], $slot['end']], $slots));
        // Files used only by a slot's playlist are part of the publication too.
        $night = $this->upload('Noite', UploadedFile::fake()->createWithContent('noite.png', $this->png(640, 360)));
        $dinner = $this->playlist('Jantar');
        $this->post(route('adm.tvs.items.store', $dinner->id), ['version' => 1, 'type' => 'image', 'media_id' => $night->id])->assertRedirect();
        $this->post(route('adm.tvs.slots.store', $this->tv2->id), ['version' => 0, 'playlist_id' => $dinner->id, 'start' => '19:00', 'end' => '23:00'])->assertSessionHas('status');
        $this->configure($this->tv2, $lunch, 1);
        $this->publish($this->tv2)->assertSessionHas('status');
        $this->assertEqualsCanonicalizing([$image->checksum, $night->checksum], array_column($this->manifest('TV02')->json('publication.assets'), 'checksum'));
        $this->withCookie(Signage::COOKIE, $this->tokens['TV02'])->get(route('tv.media', $night->checksum))->assertOk();

        // A deactivated file stays on the TV that has it, but blocks the next publication until it leaves the playlist.
        $this->put(route('adm.tvs.media.state', $image->id), ['active' => 0])->assertRedirect();
        $this->post(route('adm.tvs.items.store', $lunch->id), ['version' => 2, 'type' => 'menu'])->assertRedirect();
        $this->publish($this->tv1)->assertSessionHasErrors('publish');
        $this->withCookie(Signage::COOKIE, $this->tokens['TV01'])->get(route('tv.media', $image->checksum))->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'tv.published', 'target_id' => $this->tv1->id]);
    }

    public function test_tv_work_never_takes_the_lock_that_every_sale_takes(): void
    {
        // Doc 07 / D-15: TV content must not hold up a sale or a kitchen dispatch. Every POS command locks the
        // establishment row; the TV work locks only its own rows, and reads its files outside any transaction.
        $locks = [];
        DB::listen(function ($query) use (&$locks) {
            if (preg_match('/from `establishments`.*for update/i', $query->sql)) {
                $locks[] = $query->sql;
            }
        });
        $image = $this->upload('Promoção', UploadedFile::fake()->createWithContent('p.png', $this->png(640, 360)));
        $playlist = $this->playlist('Entrada');
        $this->post(route('adm.tvs.items.store', $playlist->id), ['version' => 1, 'type' => 'image', 'media_id' => $image->id])->assertRedirect();
        $this->post(route('adm.tvs.items.store', $playlist->id), ['version' => 2, 'type' => 'menu'])->assertRedirect();
        $item = $playlist->items()->firstOrFail();
        $this->post(route('adm.tvs.items.move', [$playlist->id, $item->id, 'down']), ['version' => 3])->assertRedirect();
        $this->configure($this->tv1, $playlist);
        $this->post(route('adm.tvs.slots.store', $this->tv1->id), ['version' => 1, 'playlist_id' => $playlist->id, 'start' => '11:00', 'end' => '15:00'])->assertSessionHas('status');
        $this->publish($this->tv1)->assertSessionHas('status');
        $this->put(route('adm.tvs.media.state', $image->id), ['active' => 0])->assertRedirect();
        $this->manifest('TV01', '?a=1')->assertOk();
        $this->assertSame(1, TvPublication::count());
        $this->assertSame([], $locks);
    }

    private function upload(string $title, UploadedFile $file): TvMedia
    {
        $this->signedIn($this->admin)->post(route('adm.tvs.media.upload'), ['title' => $title, 'file' => $file])->assertSessionHasNoErrors();

        return TvMedia::where('title', $title)->firstOrFail();
    }

    private function playlist(string $name): TvPlaylist
    {
        $this->signedIn($this->admin)->post(route('adm.tvs.playlists.store'), ['name' => $name])->assertRedirect();

        return TvPlaylist::where('name', $name)->firstOrFail();
    }

    private function configure(Device $tv, TvPlaylist $playlist, int $version = 0): void
    {
        $this->signedIn($this->admin)->put(route('adm.tvs.configure', $tv->id), ['version' => $version, 'default_playlist_id' => $playlist->id])->assertSessionHas('status');
    }

    private function publish(Device $tv): TestResponse
    {
        return $this->signedIn($this->admin)->post(route('adm.tvs.publish', $tv->id), ['checksum' => Signage::draft($tv)['checksum']]);
    }

    private function manifest(string $code, string $query = ''): TestResponse
    {
        return $this->withCookie(Signage::COOKIE, $this->tokens[$code])->get(route('tv.manifest').$query);
    }

    /** PNG header with the given size (enough for the type and size checks; GD is not needed). */
    private function png(int $width, int $height): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress(str_repeat("\x00", 16))).$chunk('IEND', '');
    }

    /** Smallest file whose real type is detected as MP4. */
    private function mp4(): string
    {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64);
    }
}
