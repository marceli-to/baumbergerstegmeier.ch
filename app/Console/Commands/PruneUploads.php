<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\Image;
use App\Support\Glide;
use App\Support\Uploads;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Finds uploads nothing shows any more and, with --force, deletes them the
 * way the admin's delete buttons do (row soft-deleted, file and image cache
 * removed):
 *
 * - images and files without an owner: uploaded in a "… hinzufügen" form
 *   that was never saved
 * - images and files whose owner was deleted (before DeletesUploads)
 * - files on disk of rows that are already deleted
 * - files in storage/app/public/uploads without any row
 *
 * Only what is older than --hours (24), so a form being filled in is left
 * alone. Without --force it only reports.
 */
class PruneUploads extends Command
{
  protected $signature = 'images:prune
    {--hours=24 : Only uploads older than this}
    {--force : Delete them (otherwise only report)}';

  protected $description = 'Report (or with --force delete) uploaded images and files nothing shows any more';

  public function handle(): int
  {
    $before = now()->subHours(max(0, (int) $this->option('hours')));
    $dir = 'public/uploads';
    $exists = fn($name) => Storage::exists("{$dir}/{$name}");

    $images = $this->unused(Image::query(), 'imageable', $before);
    $files = $this->unused(File::query(), 'fileable', $before);

    // Deleted rows whose file is still there
    $leftovers = collect([Image::onlyTrashed()->pluck('name'), File::onlyTrashed()->pluck('name')])->flatten()
      ->filter($exists)
      ->values();

    // Files no row knows
    $known = Image::withTrashed()->pluck('name')->merge(File::withTrashed()->pluck('name'))->flip();
    $strays = collect(Storage::files($dir))
      ->map(fn($path) => basename($path))
      ->reject(fn($name) => isset($known[$name]) || str_starts_with($name, '.'))
      ->filter(fn($name) => Storage::lastModified("{$dir}/{$name}") < $before->getTimestamp())
      ->values();

    $size = fn(Collection $names) => round($names->sum(fn($name) => $exists($name) ? Storage::size("{$dir}/{$name}") : 0) / 1e6, 1) . ' MB';

    $this->table(['', 'count', 'on disk'], [
      ['images without an owner or with a deleted one', $images->count(), $size($images->pluck('name'))],
      ['files (PDFs) without an owner or with a deleted one', $files->count(), $size($files->pluck('name'))],
      ['files of rows already deleted', $leftovers->count(), $size($leftovers)],
      ['files in uploads/ without any row', $strays->count(), $size($strays)],
    ]);

    $total = $images->count() + $files->count() + $leftovers->count() + $strays->count();
    if (!$total) {
      $this->components->info('Nothing to prune.');
      return self::SUCCESS;
    }

    if (!$this->option('force')) {
      if ($this->output->isVerbose()) {
        $images->pluck('name')->merge($files->pluck('name'))->merge($leftovers)->merge($strays)
          ->each(fn($name) => $this->line("  {$name}"));
      }
      $this->components->info('Nothing deleted. Run with --force to delete these (-v lists them).');
      return self::SUCCESS;
    }

    $images->each(fn(Image $image) => Uploads::deleteImage($image));
    $files->each(fn(File $file) => Uploads::deleteFile($file));
    $leftovers->merge($strays)->each(function ($name) {
      Uploads::deleteFromDisk($name);
      Glide::forget($name);
    });

    $this->components->info("Deleted {$total} uploads.");
    return self::SUCCESS;
  }

  /**
   * Rows older than $before whose owner is missing: none set, an unknown
   * type, or an id that no longer exists
   */
  private function unused(Builder $query, string $morph, $before): Collection
  {
    $rows = $query->where('created_at', '<', $before)->get();
    $owners = [];

    return $rows->filter(function ($row) use ($morph, &$owners) {
      $type = $row->{"{$morph}_type"};
      $id = $row->{"{$morph}_id"};
      if (!$type || !$id || !class_exists($type)) {
        return true;
      }
      $owners[$type] ??= $type::query()->pluck('id')->flip();
      return !isset($owners[$type][$id]);
    })->values();
  }
}
