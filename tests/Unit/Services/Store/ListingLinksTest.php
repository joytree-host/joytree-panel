<?php

namespace Pterodactyl\Tests\Unit\Services\Store;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Store\ListingLinks;

class ListingLinksTest extends TestCase
{
    /** @dataProvider youtubeProvider */
    public function testYoutube(string $input): void
    {
        $v = ListingLinks::video($input);
        $this->assertSame('youtube', $v['provider']);
        $this->assertSame('dQw4w9WgXcQ', $v['id']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $v['embed']);
        $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $v['thumbnail']);
    }

    public static function youtubeProvider(): array
    {
        return [
            ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            ['http://youtube.com/watch?v=dQw4w9WgXcQ&t=10s'],
            ['https://m.youtube.com/watch?v=dQw4w9WgXcQ'],
            ['youtu.be/dQw4w9WgXcQ'],
            ['https://youtu.be/dQw4w9WgXcQ?si=abc'],
            ['https://www.youtube.com/shorts/dQw4w9WgXcQ'],
            ['https://www.youtube.com/embed/dQw4w9WgXcQ'],
        ];
    }

    public function testVimeo(): void
    {
        $v = ListingLinks::video('https://vimeo.com/76979871');
        $this->assertSame('vimeo', $v['provider']);
        $this->assertSame('https://player.vimeo.com/video/76979871', $v['embed']);
        $this->assertNull($v['thumbnail']);
    }

    /** @dataProvider badVideoProvider */
    public function testRejectsOtherVideoLinks(string $input): void
    {
        $this->assertNull(ListingLinks::video($input));
    }

    public static function badVideoProvider(): array
    {
        return [
            [''],
            ['https://example.com/watch?v=dQw4w9WgXcQ'],
            ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ'],
            ['https://user:pw@youtube.com/watch?v=dQw4w9WgXcQ'],
            ['https://www.youtube.com/watch?v=short'],
            ['javascript:alert(1)'],
            ['https://vimeo.com/notanumber'],
        ];
    }

    public function testGithub(): void
    {
        $this->assertSame('owner/my-bot', ListingLinks::github('https://github.com/owner/my-bot'));
        $this->assertSame('owner/my-bot', ListingLinks::github('github.com/owner/my-bot.git/'));
        $this->assertSame('owner/my.bot', ListingLinks::github('owner/my.bot'));
        $this->assertNull(ListingLinks::github('https://gitlab.com/owner/bot'));
        $this->assertNull(ListingLinks::github('https://github.com/owner'));
        $this->assertNull(ListingLinks::github('../../etc/passwd'));
        $this->assertNull(ListingLinks::github(''));
    }

    public function testWebsite(): void
    {
        $this->assertSame('https://mybot.example.com/path?a=1', ListingLinks::website('https://mybot.example.com/path?a=1'));
        $this->assertSame('https://mybot.example.com', ListingLinks::website('mybot.example.com'));
        $this->assertNull(ListingLinks::website('javascript:alert(1)'));
        $this->assertNull(ListingLinks::website('data:text/html;base64,AAAA'));
        $this->assertNull(ListingLinks::website('https://user:pass@example.com'));
        $this->assertNull(ListingLinks::website('https://localhost'));
        $this->assertNull(ListingLinks::website('ftp://example.com'));
    }

    /** @dataProvider communityProvider */
    public function testCommunity(string $type, string $input, ?string $expected): void
    {
        $this->assertSame($expected, ListingLinks::community($type, $input));
    }

    public static function communityProvider(): array
    {
        return [
            ['discord', 'https://discord.gg/abc123', 'https://discord.gg/abc123'],
            ['discord', 'discord.com/invite/abc123', 'https://discord.com/invite/abc123'],
            ['discord', 'https://discord.gg.evil.test/abc', null],
            ['discord', 'https://t.me/mychannel', null],
            ['telegram', 'https://t.me/mychannel', 'https://t.me/mychannel'],
            ['whatsapp', 'https://chat.whatsapp.com/Abc123', 'https://chat.whatsapp.com/Abc123'],
            ['youtube', 'https://www.youtube.com/@mychannel', 'https://www.youtube.com/@mychannel'],
            ['x', 'https://twitter.com/me', 'https://twitter.com/me'],
            ['github', 'https://github.com/me', 'https://github.com/me'],
            ['website', 'https://mysite.example.com', 'https://mysite.example.com'],
            ['website', 'javascript:alert(1)', null],
            ['discord', 'https://user:pw@discord.gg/abc', null],
            ['nonsense', 'https://discord.gg/abc', null],
        ];
    }
}
