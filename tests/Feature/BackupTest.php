<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Nexor\Cms\Support\Backups\Backup;
use PDO;
use Tests\Concerns\CreatesAdminUsers;
use Tests\TestCase;

/**
 * Резервное копирование: архив файлов и дамп базы, по шагам и частями.
 *
 * Копия снимается с маленького «сайта» во временной папке. Архив проверяется
 * не по нашему же коду: тома склеиваются, gzip читает zlib, а tar разбирается
 * отдельным простым читателем — так, как его увидел бы чужой распаковщик.
 */
class BackupTest extends TestCase
{
    use CreatesAdminUsers, RefreshDatabase;

    protected string $root;

    protected string $longPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/backup-site-'.uniqid());
        $this->longPath = 'app/'.str_repeat('очень-длинная-папка/', 6).'Файл.php';

        $files = [
            'public/index.php' => '<?php // front',
            '.env' => 'APP_KEY=secret',
            'app/Models/Page.php' => '<?php class Page {}',
            $this->longPath => '<?php // long',
            'storage/app/public/photo.jpg' => random_bytes(300 * 1024),
            'storage/framework/cache/data/aa' => 'cache',
            'storage/logs/laravel.log' => 'log',
            'vendor/acme/lib.php' => '<?php // vendor',
            'node_modules/x/index.js' => 'js',
            '.git/HEAD' => 'ref: refs/heads/main',
        ];

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$path));
            file_put_contents($this->root.'/'.$path, $content);
        }

        // Копии лежат внутри сайта — обход обязан их пропускать.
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

    public function test_a_backup_holds_the_site_and_a_restorable_database(): void
    {
        $admin = $this->adminWith(['backups.manage']);
        User::factory()->count(3)->create();

        $backup = $this->makeBackup($admin, ['database' => true, 'files' => 'all', 'exclude_vendor' => true]);

        $this->assertSame('done', $backup['status']);
        $this->assertCount(1, $backup['parts']);
        $this->assertStringEndsWith('.tar.gz', $backup['parts'][0]['name']);

        $entries = $this->extract($backup['id']);

        $this->assertSame('<?php // front', $entries['public/index.php']);
        $this->assertSame('<?php // long', $entries[$this->longPath]);
        $this->assertSame(300 * 1024, strlen($entries['storage/app/public/photo.jpg']));

        // Кеш и логи — только папки, без содержимого.
        $this->assertArrayHasKey('storage/framework/cache/', $entries);
        $this->assertArrayNotHasKey('storage/framework/cache/data/aa', $entries);
        $this->assertArrayHasKey('storage/logs/', $entries);
        $this->assertArrayNotHasKey('storage/logs/laravel.log', $entries);

        // Без зависимостей, git и самих копий.
        $this->assertEmpty(array_filter(array_keys($entries), fn (string $path): bool => str_starts_with($path, 'vendor')
            || str_starts_with($path, 'node_modules')
            || str_starts_with($path, '.git/')
            || str_starts_with($path, 'storage/app/backups')));

        $manifest = json_decode($entries['_backup/manifest.json'], true);
        $this->assertSame('sqlite', $manifest['database']['driver']);
        $this->assertArrayHasKey('_backup/README.txt', $entries);

        // Дамп восстанавливается в пустую базу.
        $restored = new PDO('sqlite::memory:');
        $restored->exec($entries['_backup/database.sql']);

        $this->assertSame(User::query()->count(), (int) $restored->query('select count(*) from users')->fetchColumn());
        $this->assertSame(
            User::query()->orderBy('id')->pluck('email')->all(),
            $restored->query('select email from users order by id')->fetchAll(PDO::FETCH_COLUMN),
        );

        // Служебные файлы работы убраны.
        $this->assertSame([], glob($this->root.'/storage/app/backups/'.$backup['id'].'.{list,sql}', GLOB_BRACE));
    }

    public function test_a_split_backup_is_cut_into_volumes_that_join_back(): void
    {
        $admin = $this->adminWith(['backups.manage']);

        $backup = $this->makeBackup($admin, ['database' => false, 'files' => 'all', 'exclude_vendor' => true, 'part_mb' => 10]);

        $this->assertSame('done', $backup['status']);
        $this->assertCount(1, $backup['parts']);
        $this->assertStringEndsWith('.tar.gz.001', $backup['parts'][0]['name']);

        // Тома по 64 КБ: фотография в 300 КБ ляжет в несколько.
        config(['nexor.backups.part_bytes' => 64 * 1024]);
        $small = $this->makeBackup($admin, ['database' => false, 'files' => 'uploads', 'exclude_vendor' => true]);

        $this->assertGreaterThan(4, count($small['parts']));
        $this->assertSame(
            array_map(fn (int $i): string => $small['id'].'.tar.gz.'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), range(1, count($small['parts']))),
            array_column($small['parts'], 'name'),
        );

        foreach ($small['parts'] as $part) {
            $this->assertLessThanOrEqual(64 * 1024, $part['size']);
        }

        $entries = $this->extract($small['id']);

        $this->assertSame(
            file_get_contents($this->root.'/storage/app/public/photo.jpg'),
            $entries['storage/app/public/photo.jpg'],
        );
        $this->assertArrayNotHasKey('public/index.php', $entries);
        $this->assertArrayNotHasKey('_backup/database.sql', $entries);
    }

    public function test_short_steps_still_finish_the_backup(): void
    {
        config(['nexor.backups.step_seconds' => 0.000001]);

        $backup = $this->makeBackup($this->adminWith(['backups.manage']), ['database' => true, 'files' => 'all', 'exclude_vendor' => false]);

        $this->assertSame('done', $backup['status']);

        $entries = $this->extract($backup['id']);

        $this->assertSame('<?php // vendor', $entries['vendor/acme/lib.php']);
        $this->assertSame(300 * 1024, strlen($entries['storage/app/public/photo.jpg']));
        $this->assertStringContainsString('CREATE TABLE', $entries['_backup/database.sql']);
    }

    public function test_a_volume_can_be_downloaded_and_the_backup_deleted(): void
    {
        $admin = $this->adminWith(['backups.manage']);
        $backup = $this->makeBackup($admin, ['database' => true, 'files' => 'none']);

        $this->actingAs($admin)
            ->get($backup['parts'][0]['url'])
            ->assertOk()
            ->assertDownload($backup['parts'][0]['name']);

        $this->actingAs($admin)->getJson(route('admin.api.backups.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $backup['id']);

        $this->actingAs($admin)->deleteJson(route('admin.api.backups.destroy', $backup['id']))->assertOk();

        $this->assertSame([], glob($this->root.'/storage/app/backups/'.$backup['id'].'*'));
    }

    public function test_backups_need_their_own_permission(): void
    {
        $this->actingAs($this->adminWith(['settings.update']))
            ->getJson(route('admin.api.backups.index'))
            ->assertForbidden();

        $this->actingAs($this->adminWith(['settings.update']))
            ->postJson(route('admin.api.backups.store'), ['database' => true, 'files' => 'all'])
            ->assertForbidden();
    }

    public function test_only_real_backups_are_reachable(): void
    {
        $admin = $this->adminWith(['backups.manage']);
        file_put_contents($this->root.'/secret.txt', 'secret');

        foreach (['secret.txt', 'backup_x', 'backup_2026-01-01_000000_none'] as $id) {
            $this->actingAs($admin)->get('/admin/api/backups/'.$id.'/download/0')->assertNotFound();
        }

        // Путь со слешами до контроллера не доходит: это уже адрес панели, а не файл.
        $this->actingAs($admin)->get('/admin/api/backups/..%2F..%2Fsecret.txt/download/0')
            ->assertDontSee('secret', false);

        $this->actingAs($admin)->postJson(route('admin.api.backups.store'), ['database' => false, 'files' => 'none'])
            ->assertStatus(422);
    }

    public function test_a_second_backup_waits_for_the_first(): void
    {
        $admin = $this->adminWith(['backups.manage']);

        $this->actingAs($admin)->postJson(route('admin.api.backups.store'), ['database' => true, 'files' => 'all'])->assertCreated();
        $this->actingAs($admin)->postJson(route('admin.api.backups.store'), ['database' => true, 'files' => 'all'])->assertStatus(409);
    }

    public function test_the_console_command_makes_a_backup_and_keeps_the_latest(): void
    {
        $this->artisan('nexor:backup', ['--files' => 'uploads'])->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('nexor:backup', ['--files' => 'uploads', '--no-db' => true, '--keep' => 1])->assertSuccessful();

        $backups = Backup::all();

        $this->assertCount(1, $backups);
        $this->assertFalse($backups[0]->data['options']['database']);

        $entries = $this->extract($backups[0]->id());
        $this->assertArrayHasKey('storage/app/public/photo.jpg', $entries);
    }

    /**
     * Создаёт копию через API и зовёт шаги, пока она не будет готова.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function makeBackup(User $admin, array $options): array
    {
        $backup = $this->actingAs($admin)
            ->postJson(route('admin.api.backups.store'), $options)
            ->assertCreated()
            ->json('data');

        for ($i = 0; $i < 500 && $backup['status'] === 'running'; $i++) {
            $backup = $this->step($admin, $backup['id'])->json('data');
        }

        return $backup;
    }

    protected function step(User $admin, string $id): TestResponse
    {
        return $this->actingAs($admin)->postJson(route('admin.api.backups.step', $id))->assertOk();
    }

    /**
     * Склеивает тома, распаковывает gzip и разбирает tar.
     *
     * @return array<string, string> путь => содержимое; у папок путь с «/» и пустое содержимое
     */
    protected function extract(string $id): array
    {
        $directory = $this->root.'/storage/app/backups';
        $volumes = glob($directory.'/'.$id.'.tar.gz*');
        sort($volumes);

        $joined = $directory.'/joined.tar.gz';
        file_put_contents($joined, implode('', array_map('file_get_contents', $volumes)));

        $tar = '';
        $gz = gzopen($joined, 'rb');

        while (! gzeof($gz)) {
            $tar .= gzread($gz, 1024 * 1024);
        }

        gzclose($gz);
        unlink($joined);

        $entries = [];
        $offset = 0;
        $longName = null;

        while ($offset + 512 <= strlen($tar)) {
            $header = substr($tar, $offset, 512);

            if (trim($header, "\0") === '') {
                break;
            }

            $this->assertSame("ustar\0", substr($header, 257, 6));

            $checksum = octdec(trim(substr($header, 148, 8), "\0 "));
            $this->assertSame($checksum, array_sum(array_map('ord', str_split(substr_replace($header, str_repeat(' ', 8), 148, 8)))));

            $name = rtrim(substr($header, 0, 100), "\0");
            $prefix = rtrim(substr($header, 345, 155), "\0");
            $size = octdec(trim(substr($header, 124, 12), "\0 "));
            $type = $header[156];
            $content = substr($tar, $offset + 512, $size);
            $offset += 512 + (int) ceil($size / 512) * 512;

            if ($type === 'x') {
                preg_match('/^\d+ path=(.*)\n$/s', $content, $match);
                $longName = $match[1];

                continue;
            }

            $path = $longName ?? ($prefix === '' ? $name : $prefix.'/'.$name);
            $longName = null;
            $entries[$path] = $type === '5' ? '' : $content;
        }

        return $entries;
    }
}
