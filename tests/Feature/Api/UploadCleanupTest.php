<?php

namespace Tests\Feature\Api;

use App\Models\Article;
use App\Models\File;
use App\Models\Image;
use App\Models\Project;
use App\Models\Publication;
use Illuminate\Support\Facades\Storage;

/**
 * Deleting an entry deletes its images and files (DeletesUploads);
 * images:prune finds the uploads nothing shows any more
 */
class UploadCleanupTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    private function upload(string $name, int $age = 0): void
    {
        Storage::put("public/uploads/{$name}", 'x');
        touch(Storage::path("public/uploads/{$name}"), time() - $age);
    }

    public function testDeletingAnEntryDeletesItsImages()
    {
        $article = Article::forceCreate(['category' => 'K', 'title' => 'T', 'text' => '', 'publish' => 1]);
        $other = Article::forceCreate(['category' => 'K', 'title' => 'U', 'text' => '', 'publish' => 1]);
        $this->upload('mine.jpg');
        $this->upload('theirs.jpg');
        $mine = $this->image(['name' => 'mine.jpg', 'imageable_type' => Article::class, 'imageable_id' => $article->id]);
        $theirs = $this->image(['name' => 'theirs.jpg', 'imageable_type' => Article::class, 'imageable_id' => $other->id]);

        $this->deleteJson("/api/article/{$article->id}")->assertOk();

        $this->assertSoftDeleted('images', ['id' => $mine->id]);
        Storage::assertMissing('public/uploads/mine.jpg');
        $this->assertNotSoftDeleted('images', ['id' => $theirs->id]);
        Storage::assertExists('public/uploads/theirs.jpg');
    }

    public function testDeletingAPublicationDeletesItsFilesToo()
    {
        $publication = Publication::forceCreate(['title' => 'P', 'year' => 2020, 'publish' => 1]);
        $this->upload('cover.jpg');
        $this->upload('article.pdf');
        $image = $this->image(['name' => 'cover.jpg', 'imageable_type' => Publication::class, 'imageable_id' => $publication->id]);
        $file = $this->file(['name' => 'article.pdf', 'fileable_type' => Publication::class, 'fileable_id' => $publication->id]);

        $this->deleteJson("/api/publication/{$publication->id}")->assertOk();

        $this->assertSoftDeleted('images', ['id' => $image->id]);
        $this->assertSoftDeleted('files', ['id' => $file->id]);
        Storage::assertMissing('public/uploads/cover.jpg');
        Storage::assertMissing('public/uploads/article.pdf');
    }

    public function testDeletingAProjectDeletesItsImages()
    {
        $project = Project::forceCreate(['slug' => 'p', 'title' => 'P', 'type' => 'Neubau', 'year' => 2020, 'publish' => 1]);
        $this->upload('p.jpg');
        $image = $this->image(['name' => 'p.jpg', 'imageable_type' => Project::class, 'imageable_id' => $project->id]);

        $this->deleteJson("/api/project/{$project->id}")->assertOk();

        $this->assertSoftDeleted('images', ['id' => $image->id]);
        Storage::assertMissing('public/uploads/p.jpg');
    }

    public function testPruneReportsAndWithForceDeletesWhatNothingShows()
    {
        $article = Article::forceCreate(['category' => 'K', 'title' => 'T', 'text' => '', 'publish' => 1]);
        $old = now()->subDays(2);
        $day = 2 * 86400;

        // Kept: attached, or uploaded just now (a form being filled in)
        $this->upload('used.jpg', $day);
        $used = $this->image(['name' => 'used.jpg', 'imageable_type' => Article::class, 'imageable_id' => $article->id]);
        $this->upload('fresh.jpg');
        $fresh = $this->image(['name' => 'fresh.jpg']);
        $this->upload('fresh-stray.jpg');

        // Pruned: no owner, owner gone, file of a deleted row, file without a row
        $this->upload('loose.jpg', $day);
        $loose = $this->image(['name' => 'loose.jpg']);
        $this->upload('orphan.pdf', $day);
        $orphan = $this->file(['name' => 'orphan.pdf', 'fileable_type' => Publication::class, 'fileable_id' => 999]);
        $this->upload('leftover.jpg', $day);
        $this->image(['name' => 'leftover.jpg'])->delete();
        $this->upload('stray.jpg', $day);

        // created_at isn't mass assignable
        foreach ([[Image::class, $used], [Image::class, $loose], [File::class, $orphan]] as [$model, $row]) {
            $model::withTrashed()->whereKey($row->id)->update(['created_at' => $old]);
        }
        Image::withTrashed()->where('name', 'leftover.jpg')->update(['created_at' => $old]);

        $this->artisan('images:prune')->expectsOutputToContain('Run with --force')->assertSuccessful();
        Storage::assertExists('public/uploads/loose.jpg');
        $this->assertNotSoftDeleted('images', ['id' => $loose->id]);

        $this->artisan('images:prune', ['--force' => true])->expectsOutputToContain('Deleted 4 uploads')->assertSuccessful();

        $this->assertSoftDeleted('images', ['id' => $loose->id]);
        $this->assertSoftDeleted('files', ['id' => $orphan->id]);
        foreach (['loose.jpg', 'orphan.pdf', 'leftover.jpg', 'stray.jpg'] as $name) {
            Storage::assertMissing("public/uploads/{$name}");
        }
        $this->assertNotSoftDeleted('images', ['id' => $used->id]);
        $this->assertNotSoftDeleted('images', ['id' => $fresh->id]);
        foreach (['used.jpg', 'fresh.jpg', 'fresh-stray.jpg'] as $name) {
            Storage::assertExists("public/uploads/{$name}");
        }

        $this->artisan('images:prune')->expectsOutputToContain('Nothing to prune')->assertSuccessful();
    }
}
