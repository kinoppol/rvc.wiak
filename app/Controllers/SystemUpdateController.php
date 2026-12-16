<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Models\AuditLog;
use App\Models\Migration;
use App\Models\User;
use App\Services\SelfUpdate;
use Throwable;

/**
 * /admin/update: check for and apply code updates from git (see
 * App\Services\SelfUpdate). Admin-only, judged on the real account, and
 * refused while impersonating. Results go through the session and a
 * redirect (PRG), so refreshing the page never re-runs git.
 */
final class SystemUpdateController extends Controller
{
    private const RESULT_KEY = 'self_update_result';

    private function requireAdmin(): array
    {
        $this->requireLogin();
        $real = Auth::realUser();
        if (!$real || !in_array('admin', User::rolesFor((int) $real['id']), true)) {
            $this->redirect('/');
        }
        return $real;
    }

    public function index(): void
    {
        $this->requireAdmin();
        $result = $_SESSION[self::RESULT_KEY] ?? null;
        unset($_SESSION[self::RESULT_KEY]);

        $unavailable = SelfUpdate::unavailable();
        $this->page('admin/update', [
            'pageTitle'   => 'อัปเดตระบบ',
            'unavailable' => $unavailable,
            'permission'  => $unavailable ? null : SelfUpdate::permissionProblem(),
            'status'      => $unavailable ? null : SelfUpdate::status(),
            'result'      => is_array($result) ? $result : null,
            'history'     => AuditLog::byAction('system.update', 15),
            'impersonating' => Auth::isImpersonating(),
        ]);
    }

    public function check(): void
    {
        $this->requireAdmin();
        Csrf::verifyRequestOrFail();
        $this->guard();

        @set_time_limit(180);
        session_write_close(); // don't lock the admin's other tabs while git runs
        $r = SelfUpdate::check();
        session_start();

        $_SESSION[self::RESULT_KEY] = ['kind' => 'check'] + $r;
        $this->redirect('/admin/update');
    }

    public function run(): void
    {
        $real = $this->requireAdmin();
        Csrf::verifyRequestOrFail();
        $this->guard();

        @set_time_limit(300);
        session_write_close();
        $r = SelfUpdate::update();

        $migrated = [];
        $migrationError = '';
        if ($r['ok']) {
            try {
                foreach (Migration::runAllPending((int) $real['id']) as $m) {
                    $migrated[] = $m['filename'];
                    AuditLog::record((int) $real['id'], null, 'migration.run', 'migration', null, $m['filename'] . " ({$m['statements']} statements)");
                }
            } catch (Throwable $e) {
                $migrationError = $e->getMessage();
            }
        }
        session_start();

        $details = ($r['ok'] ? 'ok ' : 'failed ') . $r['from'] . ' -> ' . $r['to']
            . ($migrated ? ' | migrations: ' . implode(', ', $migrated) : '')
            . ($migrationError !== '' ? ' | migration error' : '')
            . ($r['ok'] ? '' : ' | ' . $r['message']);
        AuditLog::record((int) $real['id'], null, 'system.update', 'system', null, mb_substr($details, 0, 500));

        $_SESSION[self::RESULT_KEY] = ['kind' => 'update'] + $r + [
            'migrated' => $migrated,
            'migration_error' => $migrationError,
        ];
        $this->redirect('/admin/update');
    }

    /** Stop before touching git if the page itself would refuse. */
    private function guard(): void
    {
        if (Auth::isImpersonating()) {
            $this->fail('ไม่สามารถอัปเดตระบบระหว่างสวมสิทธิ์ผู้อื่น');
        }
        $why = SelfUpdate::unavailable() ?? SelfUpdate::permissionProblem();
        if ($why !== null) {
            $this->fail($why);
        }
    }

    private function fail(string $message): void
    {
        $_SESSION[self::RESULT_KEY] = ['kind' => 'error', 'ok' => false, 'message' => $message, 'output' => ''];
        $this->redirect('/admin/update');
    }
}
