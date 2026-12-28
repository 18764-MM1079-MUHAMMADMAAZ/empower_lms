<?php

namespace Tests\Unit;

use App\Modules\Courses\Data\VideoLink;
use App\Modules\Courses\Services\LessonText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LessonContentTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_text_keeps_formatting_and_nothing_that_runs_or_loads(string $html, string $expected): void
    {
        $this->assertSame($expected, (new LessonText)->clean($html));
    }

    /** @return array<string, array{string, string}> */
    public static function texts(): array
    {
        $link = 'rel="noopener noreferrer nofollow" target="_blank"';

        return [
            'formatting' => ['<h2>A</h2><p><b>b</b> <em>c</em></p><ul><li>d</li></ul>', '<h2>A</h2><p><b>b</b> <em>c</em></p><ul><li>d</li></ul>'],
            'script' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'],
            'event handler' => ['<p onclick="alert(1)" style="color:red" class="x">a</p>', '<p>a</p>'],
            'image' => ['<p>a<img src="x" onerror="alert(1)"></p>', '<p>a</p>'],
            'frame' => ['<iframe src="https://evil.example"></iframe><p>a</p>', '<p>a</p>'],
            'svg' => ['<svg onload="alert(1)"><text>x</text></svg><p>a</p>', '<p>a</p>'],
            'form' => ['<form action="https://evil.example"><input name="password">a</form>', 'a'],
            'unknown element keeps its text' => ['<article>a</article>', 'a'],
            'link' => ['<a href="https://example.com" target="_self">a</a>', '<a href="https://example.com" '.$link.'>a</a>'],
            'script link' => ['<a href="javascript:alert(1)">a</a>', '<a '.$link.'>a</a>'],
            'hidden script link' => ['<a href="java&#x09;script:alert(1)">a</a>', '<a '.$link.'>a</a>'],
            'data link' => ['<a href="data:text/html,x">a</a>', '<a '.$link.'>a</a>'],
            'own page link' => ['<a href="/logout">a</a>', '<a '.$link.'>a</a>'],
        ];
    }

    public function test_text_without_a_word_is_empty(): void
    {
        $text = new LessonText;

        $this->assertTrue($text->isEmpty('<p>&nbsp;<br> </p>'));
        $this->assertFalse($text->isEmpty('<p>0</p>'));
    }

    #[DataProvider('videos')]
    public function test_only_youtube_and_vimeo_videos_are_accepted(string $url, ?string $player): void
    {
        $this->assertSame($player, VideoLink::fromUrl($url)?->playerUrl());
    }

    /** @return array<string, array{string, string|null}> */
    public static function videos(): array
    {
        $youTube = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0';

        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10', $youTube],
            'short' => [' https://youtu.be/dQw4w9WgXcQ?si=x ', $youTube],
            'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', $youTube],
            'vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?dnt=1'],
            'private vimeo' => ['https://vimeo.com/76979871/abcdef0123', 'https://player.vimeo.com/video/76979871?dnt=1&h=abcdef0123'],
            'vimeo player' => ['https://player.vimeo.com/video/76979871?h=abcdef0123', 'https://player.vimeo.com/video/76979871?dnt=1&h=abcdef0123'],
            'other host' => ['https://evil.example/watch?v=dQw4w9WgXcQ', null],
            'lookalike host' => ['https://www.youtube.com.evil.example/watch?v=dQw4w9WgXcQ', null],
            'host as user' => ['https://www.youtube.com@evil.example/watch?v=dQw4w9WgXcQ', null],
            'script' => ['javascript://www.youtube.com/watch?v=dQw4w9WgXcQ', null],
            'markup in the ID' => ['https://www.youtube.com/watch?v="><script>', null],
            'list as ID' => ['https://www.youtube.com/watch?v[]=dQw4w9WgXcQ', null],
            'channel' => ['https://www.youtube.com/@someone', null],
            'bad vimeo key' => ['https://vimeo.com/76979871/x"y', null],
            'nothing' => ['', null],
        ];
    }

    public function test_the_address_in_the_form_gives_the_same_video(): void
    {
        foreach (['https://youtu.be/dQw4w9WgXcQ', 'https://vimeo.com/76979871', 'https://vimeo.com/76979871/abcdef0123'] as $url) {
            $this->assertEquals(VideoLink::fromUrl($url), VideoLink::fromUrl(VideoLink::fromUrl($url)->pageUrl()));
        }
    }
}
