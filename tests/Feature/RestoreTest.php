<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Nexor\Cms\Models\Setting;
use Nexor\Cms\Support\Backups\ArchiveWriter;
use Nexor\Cms\Support\Backups\Backup;
use Nexor\Cms\Support\Backups\BackupRunner;
use Nexor\Cms\Support\Backups\Restore;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Восстановление из копии: файлы и база возвращаются такими, какими были.
 *
 * Шаги восстановления идут по токену, без сессии: база по ходу заменяется
 * вместе с таблицей сессий и пользователями.
 */
class RestoreTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/restore-site-'.uniqid());

        $files = [
            'public/index.php' => '<?php // front',
            '.env' => 'APP_KEY=old',
            'app/Models/Page.php' => '<?php class Page {}',
            'storage/app/public/photo.jpg' => random_bytes(200 * 1024),
            'vendor/acme/lib.php' => '<?php // old vendor',
            'bootstrap/cache/config.php' => '<?php return ["db" => "old-site"];',
        ];

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$path));
            file_put_contents($this->root.'/'.$path, $content);
        }

        config([
            'nexor.backups.root' => $this->root,
            'nexor.backups.path' => $this->root.'/storage/app/backups',
            'nexor.backups.step_seconds' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_files_and_database_come_back_from_a_backup(): void
    {
        $admin = $this->adminWith(['backups.restore']);
        User::factory()->count(2)->create();
        Setting::put('site.name', "Сайт; с точкой с запятой\nи 'кавычками' \\ слешем;");

        $backup = $this->backup(['database' => true, 'files' => 'all', 'exclude_vendor' => false]);
        $users = User::query()->orderBy('id')->pluck('email')->all();

        // Ломаем сайт после копии.
        file_put_contents($this->root.'/public/index.php', '<?php // broken');
        unlink($this->root.'/app/Models/Page.php');
        file_put_contents($this->root.'/app/new.php', '<?php // added later');
        file_put_contents($this->root.'/.env', 'APP_KEY=new');
        file_put_contents($this->root.'/vendor/acme/lib.php', '<?php // new vendor');
        unlink($this->root.'/bootstrap/cache/config.php');
        User::factory()->create();
        Setting::put('site.name', 'Испорчено');

        $restore = $this->restore($admin, $backup->id(), ['files' => true, 'database' => true]);

        $this->assertSame('done', $restore['status'], (string) $restore['error']);

        $this->assertSame('<?php // front', file_get_contents($this->root.'/public/index.php'));
        $this->assertSame('<?php class Page {}', file_get_contents($this->root.'/app/Models/Page.php'));
        $this->assertSame(200 * 1024, filesize($this->root.'/storage/app/public/photo.jpg'));

        // Лишнее не удаляется; .env, vendor и кеш конфига старого сайта — не трогаем.
        $this->assertFileExists($this->root.'/app/new.php');
        $this->assertSame('APP_KEY=new', file_get_contents($this->root.'/.env'));
        $this->assertSame('<?php // new vendor', file_get_contents($this->root.'/vendor/acme/lib.php'));
        $this->assertFileDoesNotExist($this->root.'/bootstrap/cache/config.php');

        $this->assertSame($users, User::query()->orderBy('id')->pluck('email')->all());
        $this->assertSame("Сайт; с точкой с запятой\nи 'кавычками' \\ слешем;", Setting::query()->where('key', 'site.name')->value('value'));

        // Дамп, вынутый из архива, убран.
        $this->assertFileDoesNotExist($this->root.'/storage/app/backups/restore.sql');
    }

    public function test_env_and_vendor_are_restored_only_on_request(): void
    {
        $admin = $this->adminWith(['backups.restore']);
        $backup = $this->backup(['database' => false, 'files' => 'all', 'exclude_vendor' => false]);

        file_put_contents($this->root.'/.env', 'APP_KEY=new');
        file_put_contents($this->root.'/vendor/acme/lib.php', '<?php // new vendor');

        $restore = $this->restore($admin, $backup->id(), ['files' => true, 'database' => false, 'env' => true, 'vendor' => true]);

        $this->assertSame('done', $restore['status']);
        $this->assertSame('APP_KEY=old', file_get_contents($this->root.'/.env'));
        $this->assertSame('<?php // old vendor', file_get_contents($this->root.'/vendor/acme/lib.php'));
    }

    public function test_short_steps_resume_inside_files_and_the_dump(): void
    {
        $admin = $this->adminWith(['backups.restore']);
        User::factory()->count(30)->create();

        // Мелкие gzip-блоки: фотография ляжет во много блоков, и шаг будет
        // обрываться посреди файла.
        config(['nexor.backups.part_bytes' => 64 * 1024]);
        $backup = $this->backup(['database' => true, 'files' => 'uploads']);
        $photo = file_get_contents($this->root.'/storage/app/public/photo.jpg');
        $count = User::query()->count();

        file_put_contents($this->root.'/storage/app/public/photo.jpg', 'broken');
        User::query()->limit(10)->delete();

        config(['nexor.backups.step_seconds' => 0.000001]);
        $restore = $this->restore($admin, $backup->id(), ['files' => true, 'database' => true]);

        $this->assertSame('done', $restore['status'], (string) $restore['error']);
        $this->assertSame($photo, file_get_contents($this->root.'/storage/app/public/photo.jpg'));
        $this->assertSame($count, User::query()->count());
    }

    public function test_steps_need_the_token_not_the_session(): void
    {
        $admin = $this->adminWith(['backups.restore']);

        // Мелкие блоки и короткие шаги — восстановление не кончится за один шаг.
        config(['nexor.backups.part_bytes' => 64 * 1024]);
        $backup = $this->backup(['database' => false, 'files' => 'uploads']);
        config(['nexor.backups.step_seconds' => 0.000001]);

        $started = $this->actingAs($admin)
            ->postJson(route('admin.api.restore.store'), ['backup' => $backup->id(), 'files' => true, 'database' => false])
            ->assertCreated();

        // Сессия для шага не нужна, а без токена — отказ.
        $this->app['auth']->forgetGuards();

        $this->postJson(route('admin.restore.step'))->assertForbidden();
        $this->postJson(route('admin.restore.step'), ['token' => 'guess'])->assertForbidden();
        $this->postJson(route('admin.restore.step'), ['token' => $started->json('token')])->assertOk();

        // Новый токен (продолжение в другой вкладке) отменяет прежний.
        $this->actingAs($admin)->postJson(route('admin.api.restore.resume'))->assertOk();
        $this->postJson(route('admin.restore.step'), ['token' => $started->json('token')])->assertForbidden();
    }

    public function test_a_site_folder_closed_for_writing_is_reported_before_the_start(): void
    {
        $admin = $this->adminWith(['backups.restore']);
        $backup = $this->backup(['database' => false, 'files' => 'uploads']);

        // Папка сайта, в которую писать нельзя: путь проходит через файл.
        config(['nexor.backups.root' => $this->root.'/public/index.php/site']);

        $message = $this->actingAs($admin)
            ->postJson(route('admin.api.restore.store'), ['backup' => $backup->id(), 'files' => true, 'database' => false])
            ->assertStatus(422)
            ->json('message');

        $this->assertStringContainsString('не может писать в папку', $message);
        $this->assertNull(Restore::current());

        // Только база — пробовать можно: в папку сайта она не пишет.
        $this->actingAs($admin)
            ->postJson(route('admin.api.restore.store'), ['backup' => $backup->id(), 'files' => false, 'database' => true])
            ->assertCreated();
    }

    public function test_restore_needs_its_own_permission(): void
    {
        $backup = $this->backup(['database' => false, 'files' => 'uploads']);

        $this->actingAs($this->adminWith(['backups.manage']))
            ->postJson(route('admin.api.restore.store'), ['backup' => $backup->id(), 'files' => true, 'database' => true])
            ->assertForbidden();
    }

    public function test_paths_outside_the_site_are_never_written(): void
    {
        $admin = $this->adminWith(['backups.restore']);
        $outside = dirname($this->root).'/escaped-'.uniqid().'.php';

        // Чужой архив с «../» в пути — классическая атака на распаковку.
        $directory = Backup::directory();
        $writer = new ArchiveWriter($directory, 'evil');

        foreach (['../'.basename($outside) => '<?php // pwned', 'ok.txt' => 'fine'] as $path => $content) {
            $writer->beginFile($path, strlen($content), time());
            $writer->write($content);
            $writer->pad(strlen($content));
        }

        $writer->finish();

        $backup = $this->upload($admin, [['name' => 'evil.tar.gz', 'content' => file_get_contents($directory.'/evil.tar.gz')]]);
        unlink($directory.'/evil.tar.gz');

        $restore = $this->restore($admin, $backup, ['files' => true, 'database' => false]);

        $this->assertSame('done', $restore['status']);
        $this->assertFileDoesNotExist($outside);
        $this->assertSame('fine', file_get_contents($this->root.'/ok.txt'));
        $this->assertNotEmpty($restore['notes']);
    }

    public function test_an_archive_uploaded_in_chunks_can_be_restored(): void
    {
        $admin = $this->adminWith(['backups.restore', 'backups.manage']);

        config(['nexor.backups.part_bytes' => 64 * 1024]);
        $source = $this->backup(['database' => false, 'files' => 'uploads']);
        $volumes = array_map(fn (array $part): array => [
            'name' => $part['name'],
            'content' => file_get_contents(Backup::directory().'/'.$part['name']),
        ], $source->parts());
        $source->delete();

        $this->assertGreaterThan(1, count($volumes));

        $id = $this->upload($admin, $volumes, chunk: 10 * 1024);
        $uploaded = Backup::find($id);

        $this->assertSame(Backup::DONE, $uploaded->data['status']);
        $this->assertCount(count($volumes), $uploaded->parts());

        unlink($this->root.'/storage/app/public/photo.jpg');

        $restore = $this->restore($admin, $id, ['files' => true, 'database' => true]);

        $this->assertSame('done', $restore['status']);
        $this->assertSame(200 * 1024, filesize($this->root.'/storage/app/public/photo.jpg'));
        // Базы в архиве не было — о ней сказано, но восстановление прошло.
        $this->assertContains('В копии нет дампа базы — база не менялась.', $restore['notes']);
    }

    public function test_a_chunk_from_the_wrong_place_is_not_written(): void
    {
        $admin = $this->adminWith(['backups.restore']);

        $id = $this->actingAs($admin)
            ->postJson(route('admin.api.backups.uploads.store'), ['files' => [['name' => 'site.tar.gz', 'size' => 10]]])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)->post(route('admin.api.backups.uploads.chunk', $id), [
            'part' => 0,
            'offset' => 5,
            'chunk' => UploadedFile::fake()->createWithContent('blob', '12345'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('received', 0);

        $this->actingAs($admin)
            ->postJson(route('admin.api.backups.uploads.store'), ['files' => [['name' => 'notes.txt', 'size' => 10]]])
            ->assertStatus(422);
    }

    public function test_the_console_command_restores_files(): void
    {
        $backup = $this->backup(['database' => false, 'files' => 'all']);

        file_put_contents($this->root.'/public/index.php', '<?php // broken');

        $this->artisan('nexor:restore', ['backup' => $backup->id(), '--force' => true, '--no-db' => true])->assertSuccessful();

        $this->assertSame('<?php // front', file_get_contents($this->root.'/public/index.php'));
        $this->assertSame(Restore::DONE, Restore::current()->data['status']);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function backup(array $options): Backup
    {
        return (new BackupRunner(Backup::create($options)))->step(null);
    }

    /**
     * Запускает восстановление через API и шагает по токену до конца.
     *
     * @param  array<string, bool>  $options
     * @return array<string, mixed>
     */
    protected function restore(User $admin, string $backup, array $options): array
    {
        $started = $this->actingAs($admin)
            ->postJson(route('admin.api.restore.store'), ['backup' => $backup] + $options)
            ->assertCreated();

        $token = $started->json('token');
        $state = $started->json('data');

        for ($i = 0; $i < 1000 && $state['status'] === 'running'; $i++) {
            $state = $this->postJson(route('admin.restore.step'), ['token' => $token])->assertOk()->json('data');
        }

        return $state;
    }

    /**
     * Загружает тома кусками, как панель.
     *
     * @param  array<int, array{name: string, content: string}>  $volumes
     */
    protected function upload(User $admin, array $volumes, int $chunk = 1024 * 1024): string
    {
        $id = $this->actingAs($admin)->postJson(route('admin.api.backups.uploads.store'), [
            'files' => array_map(fn (array $volume): array => ['name' => $volume['name'], 'size' => strlen($volume['content'])], $volumes),
        ])->assertCreated()->json('data.id');

        foreach ($volumes as $index => $volume) {
            for ($offset = 0; $offset < strlen($volume['content']); $offset += $chunk) {
                $this->actingAs($admin)->post(route('admin.api.backups.uploads.chunk', $id), [
                    'part' => $index,
                    'offset' => $offset,
                    'chunk' => UploadedFile::fake()->createWithContent('blob', substr($volume['content'], $offset, $chunk)),
                ], ['Accept' => 'application/json'])->assertOk();
            }
        }

        return $id;
    }
}
