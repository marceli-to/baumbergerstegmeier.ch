<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * Renders the Glide cache ahead of visitors: requests every page in the
 * sitemap, then every /img/ URL on those pages (all sizes and formats the
 * pages ask for), a few at a time. Fails on anything but 200 and on new
 * entries in storage/logs/laravel.log, so it doubles as a check after a
 * deploy or an import. Reads and changes nothing but the image cache.
 */
class WarmImages extends Command
{
  protected $signature = 'images:warm
    {--url= : Base URL of the site (default: APP_URL)}
    {--concurrency=8 : Image requests at a time}';

  protected $description = 'Request every sitemap page and every image on them, so the image cache is rendered';

  public function handle(): int
  {
    $base = rtrim($this->option('url') ?: config('app.url'), '/');
    $concurrency = max(1, (int) $this->option('concurrency'));
    // The site's own pages; the local .test certificate is not verified
    $http = fn() => Http::withoutVerifying()->timeout(120);
    $log = storage_path('logs/laravel.log');
    $logBefore = is_file($log) ? filesize($log) : 0;

    $this->line("Warming <comment>{$base}</comment>");

    try {
      $sitemap = $http()->get("{$base}/sitemap.xml");
    }
    catch (ConnectionException $e) {
      $this->error("{$base} can't be reached: {$e->getMessage()}");
      return self::FAILURE;
    }
    if (!$sitemap->ok()) {
      $this->error("{$base}/sitemap.xml answers {$sitemap->status()}.");
      return self::FAILURE;
    }
    preg_match_all('#<loc>([^<]+)</loc>#', $sitemap->body(), $m);
    // Sitemap URLs carry APP_URL; request them on the base given
    $pages = array_map(fn($u) => $base . (parse_url($u, PHP_URL_PATH) ?? ''), $m[1]);

    $failed = [];
    $images = [];
    $this->withProgressBar($pages, function ($url) use ($http, &$failed, &$images) {
      try {
        $response = $http()->get($url);
      }
      catch (ConnectionException) {
        $failed[] = "error {$url}";
        return;
      }
      if ($response->status() !== 200) {
        $failed[] = "{$response->status()} {$url}";
      }
      // Relative (img, srcset) and absolute (og:image) URLs; not /assets/img/
      preg_match_all('#(?<=["\s])(?:https?://[^/"\s]+)?(/img/[^"\s]+)#', $response->body(), $m);
      foreach ($m[1] as $src) {
        $images[html_entity_decode($src)] = true;
      }
    });
    $this->newLine();
    $this->components->info(count($pages) . ' pages, ' . count($images) . ' image URLs');

    $started = microtime(true);
    $bar = $this->output->createProgressBar(count($images));
    foreach (array_chunk(array_keys($images), $concurrency) as $chunk) {
      $responses = Http::pool(fn(Pool $pool) => array_map(
        fn($src) => $pool->as($src)->withoutVerifying()->timeout(120)->get($base . $src),
        $chunk
      ));
      foreach ($responses as $src => $response) {
        $status = $response instanceof \Throwable ? 'error' : $response->status();
        if ($status !== 200) {
          $failed[] = "{$status} {$src}";
        }
      }
      $bar->advance(count($chunk));
    }
    $bar->finish();
    $this->newLine(2);

    $logGrew = is_file($log) && filesize($log) > $logBefore;

    foreach ($failed as $line) {
      $this->error($line);
    }
    if ($logGrew) {
      $this->warn('storage/logs/laravel.log has new entries.');
    }
    if (!$failed && !$logGrew) {
      $seconds = round(microtime(true) - $started);
      $this->components->info("All pages and images answer 200 ({$seconds} s for the images), nothing new in the log.");
    }

    return $failed || $logGrew ? self::FAILURE : self::SUCCESS;
  }
}
