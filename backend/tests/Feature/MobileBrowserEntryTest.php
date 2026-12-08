<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileBrowserEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_navigation_redirects_desktop_and_chrome_only_at_page_entry(): void
    {
        $url = 'https://kho.nhakho.vn/';
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) ';
        foreach (['Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15', $iphone.'CriOS/130.0 Mobile/15E148 Safari/604.1'] as $ua) {
            $this->get($url.'?order=123', ['Accept' => 'text/html', 'User-Agent' => $ua])->assertRedirect('https://nhakho.vn/');
            $this->getJson($url.'api/products', ['User-Agent' => $ua])->assertStatus(401);
        }
        foreach (['Version/18.0 Mobile/15E148 Safari/604.1', 'Mobile/15E148'] as $suffix) {
            $response = $this->get($url, ['Accept' => 'text/html', 'User-Agent' => $iphone.$suffix]);
            self::assertNotSame('https://nhakho.vn/', $response->headers->get('Location'));
        }
    }
}
