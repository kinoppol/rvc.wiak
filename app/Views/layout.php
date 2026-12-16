<?php
/** @var string $content */
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Url;
use App\Core\View;
use App\Models\Role;
use App\Models\RoomBooking;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEdit;
use App\Models\User;

$user = Auth::user();
$roles = $user ? User::rolesFor((int) $user['id']) : [];
$activeRole = Auth::activeRole();
$roleInfo = $activeRole ? Role::find($activeRole) : null;
$allRoles = Role::all();
$crossCount = $user ? Ticket::stats($activeRole === 'admin' ? null : (int) $user['id'])['cross'] : 0;
$isAdmin = in_array('admin', $roles, true);

$alerts = ['urgent' => [], 'warning' => []];
if ($user) {
    $alerts = Ticket::alertsFor(
        (int) $user['id'],
        User::warnDaysFor($user),
        max(1, (int) Setting::get('notify_urgent_hours', '24'))
    );
}
$editAlerts = $user ? TicketEdit::unseenFor((int) $user['id']) : [];
$alertCount = count($alerts['urgent']) + count($alerts['warning']) + count($editAlerts);
$roomsReady = $user && RoomBooking::ready();
$roomApprover = $roomsReady && RoomBooking::isApprover((int) $user['id']);
$roomPending = $roomApprover ? RoomBooking::pendingCount() : 0;
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
?><!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::e($pageTitle ?? 'ระบบมอบหมายและติดตามงาน') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= Url::asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
<link href="<?= Url::asset('vendor/bootstrap-icons/bootstrap-icons.css') ?>" rel="stylesheet">
<link href="<?= Url::asset('css/app.css') ?>" rel="stylesheet">
</head>
<body data-base="<?= Url::base() ?>" data-csrf="<?= View::e(Csrf::token()) ?>">
<?php if (!$user): ?>
  <?= $content ?>
<?php else: ?>
  <div class="sidebar-backdrop" data-sidebar-close></div>
  <div class="app-shell">
    <aside class="sidebar">
      <div class="d-flex align-items-center gap-2 justify-content-between pb-3 mb-1" style="border-bottom:1px solid rgba(255,255,255,.1)">
        <div class="d-flex align-items-center gap-2">
          <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#2563eb,#0ea5e9);display:grid;place-items:center;color:#fff;font-size:1.1rem"><i class="bi bi-clipboard2-check-fill"></i></div>
          <div style="line-height:1.25">
            <div style="color:#fff;font-weight:600;font-size:.92rem">ระบบมอบหมายงาน</div>
            <div style="color:#64748b;font-size:.72rem">EduTask Tracking v1.0</div>
          </div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-light offcanvas-sidebar-close" data-sidebar-close><i class="bi bi-x-lg"></i></button>
      </div>

      <div>
        <div style="color:#64748b;font-size:.68rem;letter-spacing:.09em;text-transform:uppercase;padding:0 4px 8px">บทบาทที่ใช้งาน</div>
        <select id="role-switcher" class="form-select form-select-sm" style="background:#1e293b;color:#e2e8f0;border-color:#334155">
          <?php foreach ($roles as $rc): $r = $allRoles[$rc] ?? null; if (!$r) { continue; } ?>
            <option value="<?= View::e($rc) ?>" <?= $rc === $activeRole ? 'selected' : '' ?>><?= View::e($r['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (count($roles) > 1 && array_key_exists('primary_role', $user) && !Auth::isImpersonating()): ?>
          <?php if ($activeRole === User::defaultRole($user)): ?>
            <div class="pt-2" style="color:#fcd34d;font-size:.74rem"><i class="bi bi-star-fill"></i> บทบาทหลักเมื่อเข้าสู่ระบบ</div>
          <?php else: ?>
            <button type="button" class="btn btn-sm btn-link p-0 pt-2 text-decoration-none" style="color:#cbd5e1;font-size:.74rem"
                    data-post="/role-primary" data-reload-on-success="1"><i class="bi bi-star"></i> ตั้งเป็นบทบาทหลัก</button>
          <?php endif; ?>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-1 pt-2">
          <?php foreach ($roles as $rc): $r = $allRoles[$rc] ?? null; if (!$r) { continue; } ?>
            <span class="badge rounded-pill" style="background:<?= View::e($r['chip_bg']) ?>;color:<?= View::e($r['chip_fg']) ?>;font-weight:500;font-size:.66rem"><i class="bi bi-<?= View::e($r['icon']) ?>"></i> <?= View::e($r['short_label']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <nav class="d-flex flex-column gap-1 mt-3">
        <div style="color:#64748b;font-size:.68rem;letter-spacing:.09em;text-transform:uppercase;padding:0 4px 8px">เมนู</div>
        <a class="side-link <?= $currentPath === Url::to('/') || rtrim($currentPath, '/') === rtrim(Url::to(''), '/') ? 'active' : '' ?>" href="<?= Url::to('/') ?>">
          <i class="bi bi-speedometer2"></i><span class="flex-fill">แดชบอร์ด / ตั๋วงาน</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/calendar') ? 'active' : '' ?>" href="<?= Url::to('/calendar') ?>">
          <i class="bi bi-calendar3"></i><span class="flex-fill">ปฏิทินกำหนดส่งงาน</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/rooms') ? 'active' : '' ?>" href="<?= Url::to('/rooms') ?>">
          <i class="bi bi-door-open"></i><span class="flex-fill">จองห้องประชุม</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/rooms/requests') ? 'active' : '' ?>" href="<?= Url::to('/rooms/requests') . ($roomPending > 0 ? '#pending' : '') ?>">
          <i class="bi bi-card-checklist"></i><span class="flex-fill"><?= $roomApprover ? 'คำขอใช้ห้อง / อนุมัติ' : 'คำขอใช้ห้องของฉัน' ?></span>
          <?php if ($roomPending > 0): ?><span class="badge rounded-pill text-bg-warning" style="font-size:.64rem" title="รออนุมัติ"><?= $roomPending ?></span><?php endif; ?>
        </a>
        <?php if ($roomApprover): ?>
        <a class="side-link <?= $currentPath === Url::to('/rooms/manage') ? 'active' : '' ?>" href="<?= Url::to('/rooms/manage') ?>">
          <i class="bi bi-sliders"></i><span class="flex-fill">จัดการห้องประชุม</span>
        </a>
        <?php endif; ?>
        <a class="side-link <?= $currentPath === Url::to('/todos') ? 'active' : '' ?>" href="<?= Url::to('/todos') ?>">
          <i class="bi bi-list-check"></i><span class="flex-fill">งานส่วนตัว (To-Do)</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/preferences') ? 'active' : '' ?>" href="<?= Url::to('/preferences') ?>">
          <i class="bi bi-bell"></i><span class="flex-fill">การแจ้งเตือนของฉัน</span>
          <?php if ($alertCount > 0): ?><span class="badge rounded-pill text-bg-danger" style="font-size:.64rem"><?= $alertCount ?></span><?php endif; ?>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/desktop/download') ? 'active' : '' ?>" href="<?= Url::to('/desktop/download') ?>">
          <i class="bi bi-download"></i><span class="flex-fill">ดาวน์โหลดแอป Windows</span>
        </a>
        <?php if ($isAdmin): ?>
        <div style="color:#64748b;font-size:.68rem;letter-spacing:.09em;text-transform:uppercase;padding:10px 4px 6px">ผู้ดูแลระบบ</div>
        <a class="side-link <?= $currentPath === Url::to('/admin/users') ? 'active' : '' ?>" href="<?= Url::to('/admin/users') ?>">
          <i class="bi bi-people-fill"></i><span class="flex-fill">จัดการผู้ใช้และบทบาท</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/org') ? 'active' : '' ?>" href="<?= Url::to('/admin/org') ?>">
          <i class="bi bi-diagram-3-fill"></i><span class="flex-fill">จัดการฝ่าย งาน แผนก</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/audit') ? 'active' : '' ?>" href="<?= Url::to('/admin/audit') ?>">
          <i class="bi bi-clock-history"></i><span class="flex-fill">Audit Log</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/migrations') ? 'active' : '' ?>" href="<?= Url::to('/admin/migrations') ?>">
          <i class="bi bi-database-gear"></i><span class="flex-fill">Migration ฐานข้อมูล</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/update') ? 'active' : '' ?>" href="<?= Url::to('/admin/update') ?>">
          <i class="bi bi-cloud-arrow-down"></i><span class="flex-fill">อัปเดตระบบ</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/desktop-releases') ? 'active' : '' ?>" href="<?= Url::to('/admin/desktop-releases') ?>">
          <i class="bi bi-box-seam"></i><span class="flex-fill">ไฟล์ติดตั้งแอป</span>
        </a>
        <a class="side-link <?= $currentPath === Url::to('/admin/settings') ? 'active' : '' ?>" href="<?= Url::to('/admin/settings') ?>">
          <i class="bi bi-gear"></i><span class="flex-fill">ตั้งค่าระบบ</span>
        </a>
        <?php endif; ?>
      </nav>

      <div class="mt-auto" style="background:rgba(37,99,235,.12);border:1px solid rgba(59,130,246,.3);border-radius:10px;padding:12px">
        <div style="color:#93c5fd;font-size:.72rem;font-weight:600;margin-bottom:4px"><i class="bi bi-diagram-3"></i> การสั่งงานข้ามขั้น</div>
        <div style="color:#94a3b8;font-size:.72rem;line-height:1.5"><?= (int) $crossCount ?> รายการ ถูกบันทึกเพื่อวิเคราะห์ภาระงานและทักษะการบริหาร</div>
      </div>
    </aside>

    <div class="main-col">
      <header class="app-header">
        <button type="button" class="btn btn-sm btn-outline-secondary sidebar-toggle" data-sidebar-open><i class="bi bi-list"></i></button>
        <div class="min-w-0">
          <div style="font-size:1.02rem;font-weight:600"><?= View::e($pageTitle ?? '') ?></div>
          <div class="text-body-secondary" style="font-size:.76rem"><?php $acad = Setting::academicTerm(); ?><?= View::e(Setting::schoolName()) ?> · ปีการศึกษา <?= $acad['year'] ?> · ภาคเรียนที่ <?= $acad['term'] === 3 ? '3 (ฤดูร้อน)' : $acad['term'] ?></div>
        </div>
        <div class="flex-fill"></div>
        <div class="dropdown">
          <button type="button" class="btn btn-sm <?= $alerts['urgent'] ? 'btn-danger' : ($alerts['warning'] ? 'btn-warning' : ($editAlerts ? 'btn-primary' : 'btn-outline-secondary')) ?> position-relative"
                  data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="การแจ้งเตือนงานใกล้ถึงกำหนด">
            <i class="bi bi-bell<?= $alertCount > 0 ? '-fill' : '' ?>"></i>
            <?php if ($alertCount > 0): ?><span class="badge rounded-pill text-bg-dark" style="font-size:.62rem"><?= $alertCount ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end shadow" style="width:min(380px,92vw);max-height:70vh;overflow-y:auto">
            <?php if ($editAlerts): ?>
              <div class="px-3 pt-2 pb-1" style="font-size:.72rem;font-weight:600;color:#1d4ed8">
                ตั๋วงานที่ถูกแก้ไข รอคุณรับทราบ (<?= count($editAlerts) ?>)
              </div>
              <?php foreach ($editAlerts as $ea): ?>
                <button type="button" class="dropdown-item d-flex flex-column gap-1" data-open-ticket="<?= (int) $ea['id'] ?>" style="white-space:normal;background:rgba(37,99,235,.10);border-bottom:1px solid var(--bs-border-color)">
                  <div style="font-size:.8rem;font-weight:500"><?= View::e($ea['title']) ?></div>
                  <div class="d-flex gap-2 flex-wrap" style="font-size:.72rem">
                    <span style="font-family:ui-monospace,monospace"><?= View::e($ea['code']) ?></span>
                    <span style="color:#1d4ed8;font-weight:600"><i class="bi bi-pencil-square"></i> แก้ไข: <?= View::e(implode(', ', $ea['labels'])) ?></span>
                  </div>
                  <div class="text-body-secondary" style="font-size:.7rem">โดย <?= View::e($ea['by_name']) ?> · <?= date('d/m/Y H:i', strtotime($ea['at'])) ?></div>
                </button>
              <?php endforeach; ?>
            <?php endif; ?>
            <div class="px-3 py-2" style="font-weight:600;font-size:.85rem">งานใกล้ถึงกำหนดส่ง</div>
            <?php if (!$alerts['urgent'] && !$alerts['warning']): ?>
              <div class="px-3 pb-2 text-body-secondary" style="font-size:.8rem">ไม่มีงานที่ต้องแจ้งเตือน</div>
            <?php endif; ?>

            <?php foreach (['urgent' => ['ด่วนที่สุด', '#b91c1c', 'rgba(220,38,38,.12)'], 'warning' => ['เตือนล่วงหน้า', '#b45309', 'rgba(217,119,6,.12)']] as $level => [$levelLabel, $fg, $bg]): ?>
              <?php if (!$alerts[$level]) { continue; } ?>
              <div class="px-3 pt-1 pb-1" style="font-size:.72rem;font-weight:600;color:<?= $fg ?>">
                <?= $levelLabel ?> (<?= count($alerts[$level]) ?>)
              </div>
              <?php foreach ($alerts[$level] as $a): ?>
                <button type="button" class="dropdown-item d-flex flex-column gap-1" data-open-ticket="<?= (int) $a['id'] ?>" style="white-space:normal;background:<?= $bg ?>;border-bottom:1px solid var(--bs-border-color)">
                  <div style="font-size:.8rem;font-weight:500"><?= View::e($a['title']) ?></div>
                  <div class="d-flex gap-2 flex-wrap" style="font-size:.72rem">
                    <span style="font-family:ui-monospace,monospace"><?= View::e($a['code']) ?></span>
                    <span style="color:<?= $fg ?>;font-weight:600">
                      <?php if ($a['isOverdue']): ?>
                        เกินกำหนดแล้ว <?= Ticket::diffLabel(new DateTimeImmutable($a['due_at']), new DateTimeImmutable()) ?>
                      <?php else: ?>
                        เหลืออีก <?= Ticket::diffLabel(new DateTimeImmutable(), new DateTimeImmutable($a['due_at'])) ?>
                      <?php endif; ?>
                    </span>
                  </div>
                  <div class="text-body-secondary" style="font-size:.7rem">
                    <?= $a['isMine'] ? 'คุณเป็นผู้รับผิดชอบ' : 'มอบหมายให้ ' . View::e($a['to_name']) ?>
                    · กำหนดส่ง <?= date('d/m/Y H:i', strtotime($a['due_at'])) ?>
                  </div>
                </button>
              <?php endforeach; ?>
            <?php endforeach; ?>

            <a class="dropdown-item text-center" href="<?= Url::to('/preferences') ?>" style="font-size:.76rem"><i class="bi bi-gear"></i> ตั้งค่าการแจ้งเตือน</a>
          </div>
        </div>
        <div class="btn-group btn-group-sm">
          <button type="button" class="btn btn-outline-secondary" data-theme-btn="light" title="Light Mode"><i class="bi bi-sun-fill"></i></button>
          <button type="button" class="btn btn-outline-secondary" data-theme-btn="dark" title="Dark Mode"><i class="bi bi-moon-stars-fill"></i></button>
          <button type="button" class="btn btn-outline-secondary" data-theme-btn="system" title="System Default"><i class="bi bi-circle-half"></i></button>
        </div>
        <div class="d-flex align-items-center gap-2" style="padding-left:12px;border-left:1px solid var(--bs-border-color)">
          <div class="text-end d-none d-sm-block" style="line-height:1.3">
            <div style="font-size:.83rem;font-weight:600"><?= View::e($user['full_name']) ?></div>
            <div style="font-size:.72rem" class="text-body-secondary"><?= View::e($roleInfo['label'] ?? '') ?></div>
          </div>
          <?php if (!empty($user['avatar_path'])): ?>
            <img src="<?= Url::to('/avatar/' . (int) $user['id']) ?>" style="width:38px;height:38px;border-radius:50%;object-fit:cover" alt="">
          <?php else: ?>
            <div style="width:38px;height:38px;border-radius:50%;background:#1e3a8a;color:#fff;display:grid;place-items:center;font-size:1rem"><i class="bi bi-<?= View::e($roleInfo['icon'] ?? 'person-fill') ?>"></i></div>
          <?php endif; ?>
          <form method="post" action="<?= Url::to('/logout') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-outline-secondary" title="ออกจากระบบ"><i class="bi bi-box-arrow-right"></i></button>
          </form>
        </div>
      </header>

      <?php if (Auth::isImpersonating()): ?>
        <div class="impersonate-banner">
          <i class="bi bi-exclamation-triangle-fill"></i>
          <span class="flex-fill">โหมดสวมสิทธิ์ (Impersonation) — คุณกำลังใช้งานในฐานะ <strong><?= View::e($user['full_name']) ?></strong> โดยผู้ดูแลระบบ ทุกการกระทำจะถูกบันทึกในระบบตรวจสอบ</span>
          <button type="button" class="btn btn-sm btn-dark" data-post="/admin/impersonate-stop" data-reload-on-success="1"><i class="bi bi-box-arrow-left"></i> ออกจากการสวมสิทธิ์</button>
        </div>
      <?php endif; ?>

      <main class="p-3 p-md-4 d-flex flex-column gap-3">
        <?= $content ?>
      </main>
    </div>
  </div>
  <div id="overlay-root"></div>
<?php endif; ?>
<script src="<?= Url::asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= Url::asset('js/app.js') ?>"></script>
</body>
</html>
