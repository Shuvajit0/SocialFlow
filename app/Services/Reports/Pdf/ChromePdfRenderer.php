<?php

namespace App\Services\Reports\Pdf;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Local headless Chrome / Chromium, driven over the DevTools protocol on a
 * pipe (`--remote-debugging-pipe`: commands on fd 3, replies on fd 4).
 * Never a TCP port: a DevTools port would let any local process drive the
 * browser while it renders. The pipe exists only between this PHP process
 * and its own Chrome child, and Chrome is closed (then killed) after each
 * render.
 * (`--print-to-pdf` can't be used: it produces nothing once scripts are
 * disabled, because Chrome prints through an internal script.)
 *
 * Locked down, in layers:
 * - JavaScript off: `--blink-settings=scriptEnabled=false` and
 *   Emulation.setScriptExecutionDisabled.
 * - Every request is paused (Fetch.enable) and failed, except the report
 *   document itself; data: URIs (fonts, logo) never hit the network stack.
 * - No network anyway: host names resolve to nothing, and every request,
 *   loopback included (`--proxy-bypass-list=<-loopback>`: Chrome bypasses
 *   proxies for localhost by default, and resolver rules don't apply to IP
 *   literals) goes to a dead proxy on 127.0.0.1:9.
 * - The page's CSP (reports/pdf.blade.php) allows only data: images and
 *   fonts and inline styles.
 * - A throwaway profile and temp dir, removed afterwards.
 */
class ChromePdfRenderer implements PdfRenderer
{
    /** Requests failed by the Fetch interceptor during the last render. */
    public array $blocked = [];

    /** @var array<int, string> argv of the last Chrome started (tests, debugging). */
    public array $lastCommand = [];

    public ?int $lastPid = null;

    /**
     * Called with (pid, profile dir) while Chrome is still running, right
     * before it is closed (tests inspect the live process).
     *
     * @var (callable(int, string): void)|null
     */
    public $beforeClose = null;

    protected int $nextId = 0;

    protected string $buffer = '';

    /** @var array<int, array<string, mixed>> */
    protected array $events = [];

    /** @var array<int, resource> */
    protected array $pipes = [];

    protected string $documentUrl = '';

    public function __construct(
        protected ?string $binary = null,
        protected int $timeout = 90,
    ) {}

    public static function findBinary(?string $configured = null): ?string
    {
        if (filled($configured)) {
            return is_executable($configured) ? $configured : null;
        }

        $finder = new ExecutableFinder;

        foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $name) {
            if (($path = $finder->find($name)) !== null) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public static function lockdownFlags(): array
    {
        return [
            '--headless',
            '--disable-gpu',
            '--no-sandbox',
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-extensions',
            '--disable-sync',
            '--disable-background-networking',
            '--disable-component-update',
            '--disable-default-apps',
            '--disable-domain-reliability',
            '--mute-audio',
            '--hide-scrollbars',
            '--blink-settings=scriptEnabled=false',
            '--host-resolver-rules=MAP * ~NOTFOUND',
            '--proxy-server=127.0.0.1:9',
            '--proxy-bypass-list=<-loopback>',
        ];
    }

    public function render(string $html): string
    {
        $binary = self::findBinary($this->binary);

        if ($binary === null) {
            throw new PdfRenderException('No Chrome / Chromium binary found: set REPORTS_CHROME_PATH.');
        }

        $dir = sys_get_temp_dir().'/report-'.Str::random(20);
        File::ensureDirectoryExists($dir.'/profile', 0700);
        File::put($dir.'/index.html', $html);
        $this->documentUrl = 'file://'.$dir.'/index.html';
        $this->blocked = [];
        $this->events = [];
        $this->buffer = '';

        $command = [$binary, ...self::lockdownFlags(), '--remote-debugging-pipe', '--user-data-dir='.$dir.'/profile', 'about:blank'];
        $this->lastCommand = $command;
        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $dir.'/stdout.log', 'w'],
            2 => ['file', $dir.'/stderr.log', 'w'],
            3 => ['pipe', 'r'],
            4 => ['pipe', 'w'],
        ], $this->pipes, $dir, ['HOME' => $dir, 'PATH' => (string) getenv('PATH')]);

        if (! is_resource($process)) {
            File::deleteDirectory($dir);

            throw new PdfRenderException('Could not start Chrome.');
        }

        $this->lastPid = proc_get_status($process)['pid'];
        $deadline = microtime(true) + $this->timeout;

        try {
            $target = $this->call('Target.createTarget', ['url' => 'about:blank'], null, $deadline);
            $session = $this->call('Target.attachToTarget', ['targetId' => $target['targetId'], 'flatten' => true], null, $deadline)['sessionId'];

            $this->call('Emulation.setScriptExecutionDisabled', ['value' => true], $session, $deadline);
            $this->call('Fetch.enable', ['patterns' => [['urlPattern' => '*']]], $session, $deadline);
            $this->call('Page.enable', [], $session, $deadline);
            $this->send('Page.navigate', ['url' => $this->documentUrl], $session);
            $this->waitForEvent('Page.loadEventFired', $session, $deadline);

            $pdf = $this->call('Page.printToPDF', [
                'printBackground' => true,
                'preferCSSPageSize' => true,
                'displayHeaderFooter' => false,
                'marginTop' => 0,
                'marginBottom' => 0,
                'marginLeft' => 0,
                'marginRight' => 0,
            ], $session, $deadline);

            $bytes = base64_decode((string) ($pdf['data'] ?? ''), true);

            if ($bytes === false || ! str_starts_with($bytes, '%PDF')) {
                throw new PdfRenderException('Chrome returned no PDF.');
            }

            if ($this->beforeClose !== null) {
                ($this->beforeClose)($this->lastPid, $dir.'/profile');
            }

            $this->send('Browser.close', []);

            return $bytes;
        } catch (PdfRenderException $e) {
            $stderr = is_file($dir.'/stderr.log') ? (string) file_get_contents($dir.'/stderr.log') : '';

            throw new PdfRenderException($e->getMessage().' '.Str::limit(trim($stderr), 500), previous: $e);
        } finally {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            $status = proc_get_status($process);

            if ($status['running']) {
                // Give Browser.close a moment, then make sure it's gone.
                usleep(200_000);
                proc_terminate($process, 9);
            }

            proc_close($process);
            File::deleteDirectory($dir);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function send(string $method, array $params, ?string $session = null): int
    {
        $id = ++$this->nextId;
        $message = ['id' => $id, 'method' => $method, 'params' => (object) $params];

        if ($session !== null) {
            $message['sessionId'] = $session;
        }

        $json = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\0";

        for ($written = 0; $written < strlen($json);) {
            $n = @fwrite($this->pipes[3], substr($json, $written));

            if ($n === false || $n === 0) {
                throw new PdfRenderException("Chrome closed the DevTools pipe ({$method}).");
            }

            $written += $n;
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function call(string $method, array $params, ?string $session, float $deadline): array
    {
        $id = $this->send($method, $params, $session);

        while (true) {
            $message = $this->read($deadline, $method);

            if (($message['id'] ?? null) === $id) {
                if (isset($message['error'])) {
                    throw new PdfRenderException("{$method} failed: ".json_encode($message['error']));
                }

                return (array) ($message['result'] ?? []);
            }

            $this->handleEvent($message);
        }
    }

    protected function waitForEvent(string $method, string $session, float $deadline): void
    {
        foreach ($this->events as $i => $event) {
            if ($event['method'] === $method && ($event['sessionId'] ?? null) === $session) {
                unset($this->events[$i]);

                return;
            }
        }

        while (true) {
            $message = $this->read($deadline, $method);
            $this->handleEvent($message);

            if (($message['method'] ?? null) === $method && ($message['sessionId'] ?? null) === $session) {
                return;
            }
        }
    }

    /**
     * Fail every paused request except the report document.
     *
     * @param  array<string, mixed>  $message
     */
    protected function handleEvent(array $message): void
    {
        if (! isset($message['method'])) {
            return;
        }

        if ($message['method'] === 'Fetch.requestPaused') {
            $params = $message['params'];
            $url = (string) ($params['request']['url'] ?? '');

            if ($url === $this->documentUrl) {
                $this->send('Fetch.continueRequest', ['requestId' => $params['requestId']], $message['sessionId'] ?? null);
            } else {
                $this->blocked[] = $url;
                $this->send('Fetch.failRequest', ['requestId' => $params['requestId'], 'errorReason' => 'BlockedByClient'], $message['sessionId'] ?? null);
            }

            return;
        }

        $this->events[] = $message;
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(float $deadline, string $waitingFor): array
    {
        while (($pos = strpos($this->buffer, "\0")) === false) {
            $left = $deadline - microtime(true);

            if ($left <= 0) {
                throw new PdfRenderException("Chrome timed out ({$waitingFor}).");
            }

            $read = [$this->pipes[4]];
            $write = $except = null;
            $ready = @stream_select($read, $write, $except, (int) $left, (int) (($left - (int) $left) * 1_000_000));

            if ($ready === false) {
                throw new PdfRenderException('Reading from Chrome failed.');
            }

            if ($ready === 0) {
                continue;
            }

            $chunk = fread($this->pipes[4], 1 << 20);

            if ($chunk === false || ($chunk === '' && feof($this->pipes[4]))) {
                throw new PdfRenderException("Chrome exited ({$waitingFor}).");
            }

            $this->buffer .= $chunk;
        }

        $json = substr($this->buffer, 0, $pos);
        $this->buffer = substr($this->buffer, $pos + 1);

        return (array) json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
