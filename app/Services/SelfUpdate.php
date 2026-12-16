<?php
declare(strict_types=1);

namespace App\Services;

/**
 * "Update system" button: brings this checkout up to date with its git
 * upstream (fetch + reset --hard, never pull, so it can't hit a merge
 * conflict). Files git doesn't track (config/config.php, storage/) are
 * untouched; tracked files edited on the server are overwritten.
 *
 * Every git argv is fixed in this file and run as an array through
 * proc_open (no shell), so nothing a user sends reaches the command line.
 * The GitHub Actions deploy does the same reset on every push to main; this
 * page is for when that didn't run, or to see what's deployed.
 */
final class SelfUpdate
{
    private static bool $enabled = true;

    /** Paths left out of the file-ownership scan. */
    private const SKIP = ['/.git/objects', '/storage/uploads', '/storage/logs', '/node_modules', '/desktop-app/bin', '/desktop-app/obj'];

    public static function configure(bool $enabled): void
    {
        self::$enabled = $enabled;
    }

    private static function root(): string
    {
        return APP_ROOT;
    }

    /** Why the button can't work here at all, or null if it can. */
    public static function unavailable(): ?string
    {
        if (!self::$enabled) {
            return "ปิดการอัปเดตจากหน้าเว็บไว้ใน config/config.php ('self_update' => false)";
        }
        if (!is_dir(self::root() . '/.git')) {
            return 'โฟลเดอร์ระบบไม่ได้ติดตั้งด้วย git clone (ไม่พบ .git)';
        }
        if (!function_exists('proc_open')) {
            return 'PHP ปิดฟังก์ชัน proc_open ไว้ (disable_functions ใน php.ini)';
        }
        $r = self::git(['--version'], 15);
        if ($r['code'] !== 0) {
            return 'เรียกคำสั่ง git ไม่ได้ในนามบัญชีที่เว็บรันอยู่ (ยังไม่ได้ติดตั้ง หรือไม่อยู่ใน PATH)';
        }
        return null;
    }

    /**
     * On Linux, every file must belong to the web account or git can't
     * rewrite it. Returns the fix command, or null when fine / not checkable.
     */
    public static function permissionProblem(): ?string
    {
        if (!function_exists('posix_geteuid') || DIRECTORY_SEPARATOR !== '/') {
            return null;
        }
        $uid = posix_geteuid();
        $root = self::root();
        $bad = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $f) use ($root): bool {
                    $rel = substr($f->getPathname(), strlen($root));
                    foreach (self::SKIP as $s) {
                        if (str_starts_with($rel, $s)) {
                            return false;
                        }
                    }
                    return true;
                }
            ),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if (@fileowner($f->getPathname()) !== $uid) {
                $bad[] = substr($f->getPathname(), strlen($root) + 1);
                if (count($bad) >= 5) {
                    break;
                }
            }
        }
        if (!$bad) {
            return null;
        }
        $user = function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? (string) $uid) : (string) $uid;
        return "บัญชีเว็บ ({$user}) ไม่ได้เป็นเจ้าของไฟล์บางไฟล์ เช่น " . implode(', ', $bad)
            . " — แก้บนเซิร์ฟเวอร์ด้วย: sudo chown -R {$user}:{$user} {$root}";
    }

    /**
     * What's deployed now. No network, so the page loads fast.
     *
     * @return array{commit:string,subject:string,date:string,branch:string,upstream:string,dirty:list<string>}
     */
    public static function status(): array
    {
        $log = self::git(['log', '-1', '--format=%h%x1f%s%x1f%ci'], 15);
        [$commit, $subject, $date] = array_pad(explode("\x1f", trim($log['out'])), 3, '');
        $branch = trim(self::git(['rev-parse', '--abbrev-ref', 'HEAD'], 15)['out']);
        $dirty = array_values(array_filter(array_map(
            static fn(string $l): string => trim(substr($l, 3)),
            explode("\n", self::git(['status', '--porcelain', '--untracked-files=no'], 30)['out'])
        )));
        return [
            'commit'   => $commit,
            'subject'  => $subject,
            'date'     => $date,
            'branch'   => $branch,
            'upstream' => self::upstream(),
            'dirty'    => $dirty,
        ];
    }

    /**
     * Fetch, then list commits on the upstream that aren't deployed yet.
     *
     * @return array{ok:bool,message:string,commits:list<string>,output:string}
     */
    public static function check(): array
    {
        $f = self::fetch();
        if (!$f['ok']) {
            return $f + ['commits' => []];
        }
        $up = self::upstream();
        $log = self::git(['log', '--no-merges', '--format=%h  %s', 'HEAD..' . $up], 30);
        $commits = array_values(array_filter(explode("\n", trim($log['out']))));
        return [
            'ok'      => true,
            'message' => $commits ? 'มีอัปเดตใหม่ ' . count($commits) . ' รายการ' : 'ระบบเป็นรุ่นล่าสุดแล้ว',
            'commits' => $commits,
            'output'  => $f['output'] . $log['out'],
        ];
    }

    /**
     * Fetch and reset --hard to the upstream.
     *
     * @return array{ok:bool,message:string,from:string,to:string,output:string}
     */
    public static function update(): array
    {
        $from = trim(self::git(['rev-parse', '--short', 'HEAD'], 15)['out']);
        $f = self::fetch();
        if (!$f['ok']) {
            return $f + ['from' => $from, 'to' => $from];
        }
        $reset = self::git(['reset', '--hard', self::upstream()], 120);
        $to = trim(self::git(['rev-parse', '--short', 'HEAD'], 15)['out']);
        $output = $f['output'] . $reset['out'];
        if ($reset['code'] !== 0) {
            return ['ok' => false, 'message' => self::explain($reset['out'], 'git reset ไม่สำเร็จ'), 'from' => $from, 'to' => $to, 'output' => $output];
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        return [
            'ok'      => true,
            'message' => $from === $to ? 'ระบบเป็นรุ่นล่าสุดอยู่แล้ว' : "อัปเดตจาก {$from} เป็น {$to} แล้ว",
            'from'    => $from,
            'to'      => $to,
            'output'  => $output,
        ];
    }

    /** @return array{ok:bool,message:string,output:string} */
    private static function fetch(): array
    {
        $out = '';
        for ($i = 1; $i <= 3; $i++) {
            $r = self::git(['fetch', '--prune', 'origin'], 120);
            $out .= $r['out'];
            if ($r['code'] === 0) {
                return ['ok' => true, 'message' => '', 'output' => $out];
            }
            // Only a DNS hiccup is worth retrying.
            if (!str_contains($r['out'], 'Could not resolve host') || $i === 3) {
                break;
            }
            sleep(2);
        }
        return ['ok' => false, 'message' => self::explain($out, 'git fetch ไม่สำเร็จ'), 'output' => $out];
    }

    private static function upstream(): string
    {
        $r = self::git(['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}'], 15);
        $u = trim($r['out']);
        return ($r['code'] === 0 && $u !== '') ? $u : 'origin/main';
    }

    /** Turn git's (LC_ALL=C, so English) error text into a hint. */
    private static function explain(string $out, string $fallback): string
    {
        $map = [
            'Could not resolve host'   => 'เซิร์ฟเวอร์แปลงชื่อ remote ไม่ได้ (DNS) หรือออกอินเทอร์เน็ตไม่ได้',
            'could not read Username'  => 'ไม่มีสิทธิ์อ่าน repository (repo ส่วนตัวต้องตั้ง deploy key แบบ read-only ให้บัญชีเว็บ)',
            'Permission denied (publickey)' => 'ไม่มีสิทธิ์อ่าน repository ผ่าน SSH (ตั้ง deploy key ให้บัญชีเว็บ)',
            'Authentication failed'    => 'ไม่มีสิทธิ์อ่าน repository',
            'dubious ownership'        => 'git ปฏิเสธ repo เพราะเจ้าของไฟล์ไม่ตรงกับบัญชีเว็บ',
            'index.lock'               => 'มี git อีกโปรเซสทำงานอยู่ (.git/index.lock) — รอสักครู่ หรือลบไฟล์นี้หากแน่ใจว่าไม่มี git รันอยู่',
            'Permission denied'        => 'บัญชีเว็บเขียนไฟล์ในโฟลเดอร์ระบบ/.git ไม่ได้ (ตรวจเจ้าของไฟล์)',
            'timed out'                => 'คำสั่ง git ใช้เวลานานเกินกำหนด',
        ];
        foreach ($map as $needle => $text) {
            if (stripos($out, $needle) !== false) {
                return $text;
            }
        }
        return $fallback;
    }

    /** @return array{code:int,out:string} */
    private static function git(array $args, int $timeout): array
    {
        $root = self::root();
        $home = getenv('HOME');
        if (!is_string($home) || $home === '' || !is_writable($home)) {
            $home = $root . '/storage/logs';
        }
        return self::run(
            ['git', '-c', 'safe.directory=' . $root, '-c', 'core.quotepath=off', ...$args],
            $timeout,
            $root,
            ['GIT_TERMINAL_PROMPT' => '0', 'HOME' => $home, 'LC_ALL' => 'C']
        );
    }

    /**
     * Run an argv array with no shell, stdout+stderr to a temp file, killed
     * after $timeout seconds.
     *
     * @return array{code:int,out:string}
     */
    private static function run(array $argv, int $timeout, string $cwd, array $env): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upd');
        if ($tmp === false) {
            return ['code' => -1, 'out' => 'cannot create temp file'];
        }
        $proc = @proc_open(
            $argv,
            [0 => ['pipe', 'r'], 1 => ['file', $tmp, 'w'], 2 => ['redirect', 1]],
            $pipes,
            $cwd,
            array_merge(getenv(), $env)
        );
        if (!is_resource($proc)) {
            @unlink($tmp);
            return ['code' => -1, 'out' => 'start failed'];
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $exit = -1;
        $timedOut = false;
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) {
                $exit = (int) $st['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc);
                break;
            }
            usleep(50000);
        }
        proc_close($proc);
        $out = (string) @file_get_contents($tmp);
        @unlink($tmp);
        if ($timedOut) {
            $out .= "\n(timed out after {$timeout}s)";
        }
        return ['code' => $timedOut ? -1 : $exit, 'out' => $out];
    }
}
