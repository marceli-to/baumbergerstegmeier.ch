<?php

namespace App\Support;

use App\Models\File;
use App\Models\Image;
use Illuminate\Support\Facades\Storage;

/**
 * Deleting an uploaded image or file: the row is soft-deleted, the file is
 * removed from every folder under storage/app/public, an image's Glide
 * renditions with it. Used by the admin's delete buttons, when an entry
 * with images/files is deleted (DeletesUploads) and by images:prune.
 */
class Uploads
{
  public static function deleteImage(Image $image): void
  {
    $image->delete();
    self::deleteFromDisk($image->name);
    Glide::forget($image->name);
  }

  public static function deleteFile(File $file): void
  {
    $file->delete();
    self::deleteFromDisk($file->name);
  }

  public static function deleteFromDisk(?string $name): void
  {
    // Only a bare file name: never a path out of the folders
    if (!$name || $name !== basename($name) || str_starts_with($name, '.')) {
      return;
    }
    foreach (Storage::allDirectories('public') as $directory) {
      Storage::delete("{$directory}/{$name}");
    }
  }
}
