<?php

namespace Tests\Unit;

use App\Support\FileGateway;
use PHPUnit\Framework\TestCase;

/** The hosting / clinic file gateway must answer Range requests, so a big video is read piece by piece (Copy to Google Drive). */
class FileGatewayRangeTest extends TestCase
{
    private $root;
    private $gw;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gw_range_' . uniqid();
        mkdir($this->root . '/Gamma-Dental/RQ-1', 0777, true);
        file_put_contents($this->root . '/Gamma-Dental/RQ-1/v.mp4', implode('', range('a', 'z')) . '0123456789'); // 36 bytes
        $this->gw = new FileGateway($this->root, 'secret');
    }

    protected function tearDown(): void
    {
        @unlink($this->root . '/Gamma-Dental/RQ-1/v.mp4');
        @rmdir($this->root . '/Gamma-Dental/RQ-1');
        @rmdir($this->root . '/Gamma-Dental');
        @rmdir($this->root);
    }

    private function get(?string $range, string $method = 'GET')
    {
        $url = FileGateway::url('http://x/files-gateway', 'secret', 'GET', 'Gamma-Dental/RQ-1/v.mp4', 60, 'v.mp4', true);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        [$status, $headers, $body] = $this->gw->handle($method, $q, $range);
        $text = '';
        if (is_callable($body)) {
            ob_start();
            $body();
            $text = ob_get_clean();
        }
        return [$status, $headers, $text];
    }

    public function test_a_range_gets_206_with_exactly_those_bytes()
    {
        [$s, $h, $b] = $this->get('bytes=2-5');
        $this->assertSame(206, $s);
        $this->assertSame('cdef', $b);
        $this->assertSame('bytes 2-5/36', $h['Content-Range']);
        $this->assertSame('4', $h['Content-Length']);
        $this->assertSame('bytes', $h['Accept-Ranges']);
    }

    public function test_open_ended_suffix_and_overlong_ranges()
    {
        [$s, $h, $b] = $this->get('bytes=30-');
        $this->assertSame([206, '456789', 'bytes 30-35/36'], [$s, $b, $h['Content-Range']]);
        [$s, , $b] = $this->get('bytes=-4');
        $this->assertSame([206, '6789'], [$s, $b]);
        [$s, $h, $b] = $this->get('bytes=34-999'); // the last piece of a file asks past the end
        $this->assertSame([206, '89', 'bytes 34-35/36'], [$s, $b, $h['Content-Range']]);
    }

    public function test_range_past_the_end_is_416_and_no_range_is_the_whole_file()
    {
        [$s, $h] = $this->get('bytes=40-50');
        $this->assertSame([416, 'bytes */36'], [$s, $h['Content-Range']]);
        [$s, $h, $b] = $this->get(null);
        $this->assertSame([200, 36], [$s, strlen($b)]);
        $this->assertArrayNotHasKey('Content-Range', $h);
        [$s, $h, $b] = $this->get('bytes=0-3', 'HEAD');
        $this->assertSame([206, '', '4'], [$s, $b, $h['Content-Length']]);
    }

    public function test_the_pieces_add_up_to_the_file_and_an_expired_address_is_refused()
    {
        $all = '';
        for ($o = 0; $o < 36; $o += 8) $all .= $this->get('bytes=' . $o . '-' . ($o + 7))[2];
        $this->assertSame(implode('', range('a', 'z')) . '0123456789', $all);
        $url = FileGateway::url('http://x/f', 'secret', 'GET', 'Gamma-Dental/RQ-1/v.mp4', -10);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        [$s] = $this->gw->handle('GET', $q, 'bytes=0-1');
        $this->assertSame(403, $s);
    }
}
