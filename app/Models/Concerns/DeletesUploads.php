<?php

namespace App\Models\Concerns;

use App\Support\Uploads;

/**
 * Deleting the model deletes its images (and files, where it has them)
 * with it, row and file on disk, as the admin's own delete buttons do.
 * Nothing else shows them: teasers and landing places point to project
 * images, and deleting a project removes those first.
 */
trait DeletesUploads
{
  protected static function bootDeletesUploads(): void
  {
    static::deleting(function ($model) {
      foreach ($model->images()->get() as $image) {
        Uploads::deleteImage($image);
      }
      if (method_exists($model, 'files')) {
        foreach ($model->files()->get() as $file) {
          Uploads::deleteFile($file);
        }
      }
    });
  }
}
