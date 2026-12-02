<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * images:warm requests the sitemap's pages and the images on them
 */
class WarmImagesTest extends TestCase
{
    private function fake(int $imageStatus): void
    {
        Http::fake([
            'https://site.test/sitemap.xml' => Http::response('<urlset><url><loc>https://elsewhere.test/projekte</loc></url></urlset>'),
            'https://site.test/projekte' => Http::response('<img src="/img/crop/a.jpg/600/0,0,0,0" srcset="/img/crop/a.jpg/1200/0,0,0,0 2x"><meta content="https://site.test/img/og/a.jpg">'),
            'https://site.test/img/*' => Http::response('', $imageStatus),
        ]);
    }

    public function test_it_requests_every_page_and_image_on_the_base_url(): void
    {
        $this->fake(200);

        $this->artisan('images:warm', ['--url' => 'https://site.test/'])
            ->expectsOutputToContain('1 pages, 3 image URLs')
            ->assertSuccessful();

        Http::assertSent(fn($request) => $request->url() === 'https://site.test/projekte');
        Http::assertSent(fn($request) => $request->url() === 'https://site.test/img/crop/a.jpg/1200/0,0,0,0');
        Http::assertSent(fn($request) => $request->url() === 'https://site.test/img/og/a.jpg');
    }

    public function test_it_fails_when_an_image_does_not_answer_200(): void
    {
        $this->fake(500);

        $this->artisan('images:warm', ['--url' => 'https://site.test'])
            ->expectsOutputToContain('500 /img/crop/a.jpg/600/0,0,0,0')
            ->assertFailed();
    }
}
