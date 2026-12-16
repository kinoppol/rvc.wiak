<?php
use App\Core\Csrf;
use App\Core\Url;
use App\Core\View;
/** @var string|null $unavailable */
/** @var string|null $permission */
/** @var array|null $status */
/** @var array|null $result */
/** @var array $history */
/** @var bool $impersonating */
$blocked = $unavailable !== null || $permission !== null || $impersonating;
?>
<div class="d-flex flex-column gap-3" style="max-width:900px">

  <?php if ($result): ?>
    <div class="alert <?= $result['ok'] ? 'alert-success' : 'alert-danger' ?> py-2 mb-0">
      <i class="bi <?= $result['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle' ?>"></i>
      <?= View::e($result['message'] ?? '') ?>
      <?php if (!empty($result['migrated'])): ?>
        <div style="font-size:.82rem" class="mt-1">รัน migration แล้ว: <?= View::e(implode(', ', $result['migrated'])) ?></div>
      <?php endif; ?>
      <?php if (!empty($result['migration_error'])): ?>
        <div style="font-size:.82rem" class="mt-1 text-danger">อัปเดตโค้ดแล้ว แต่รัน migration ไม่สำเร็จ: <?= View::e($result['migration_error']) ?> — ไปที่ <a href="<?= Url::to('/admin/migrations') ?>">Migration ฐานข้อมูล</a></div>
      <?php endif; ?>
      <?php if (!empty($result['commits'])): ?>
        <ul class="mb-0 mt-2" style="font-size:.8rem">
          <?php foreach ($result['commits'] as $c): ?><li><code><?= View::e($c) ?></code></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (trim((string) ($result['output'] ?? '')) !== ''): ?>
        <details class="mt-2"><summary style="font-size:.78rem">ผลลัพธ์จาก git</summary>
          <pre class="mb-0 mt-1" style="font-size:.72rem;white-space:pre-wrap"><?= View::e($result['output']) ?></pre>
        </details>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm" style="border-radius:14px">
    <div class="card-body">
      <div style="font-weight:600;font-size:.95rem;margin-bottom:4px"><i class="bi bi-cloud-arrow-down"></i> อัปเดตระบบ</div>
      <div class="text-body-secondary mb-3" style="font-size:.78rem">
        ดึงโค้ดรุ่นล่าสุดจาก git (<code>fetch</code> + <code>reset --hard</code>) แล้วรัน migration ที่ค้างอยู่ให้อัตโนมัติ
        ไฟล์ที่ git ไม่ได้ติดตาม เช่น <code>config/config.php</code> และ <code>storage/</code> จะไม่ถูกแตะ
        ปกติระบบจะอัปเดตเองทุกครั้งที่ push ขึ้น <code>main</code> — ใช้ปุ่มนี้เมื่อการ deploy อัตโนมัติไม่ทำงาน
      </div>

      <?php if ($unavailable !== null): ?>
        <div class="alert alert-warning py-2 mb-0" style="font-size:.85rem"><i class="bi bi-slash-circle"></i> ใช้ปุ่มอัปเดตไม่ได้: <?= View::e($unavailable) ?></div>
      <?php else: ?>
        <?php if ($status): ?>
          <table class="table table-sm mb-3" style="font-size:.82rem;max-width:640px">
            <tr><th style="width:160px">รุ่นปัจจุบัน</th><td><code><?= View::e($status['commit']) ?></code> <?= View::e($status['subject']) ?></td></tr>
            <tr><th>เมื่อ</th><td><?= View::e($status['date']) ?></td></tr>
            <tr><th>branch</th><td><code><?= View::e($status['branch']) ?></code> → <code><?= View::e($status['upstream']) ?></code></td></tr>
          </table>
          <?php if ($status['dirty']): ?>
            <div class="alert alert-warning py-2" style="font-size:.8rem">
              <i class="bi bi-exclamation-triangle"></i> ไฟล์ที่ถูกแก้บนเซิร์ฟเวอร์และ<strong>จะถูกทับ</strong>เมื่ออัปเดต:
              <ul class="mb-0 mt-1"><?php foreach ($status['dirty'] as $f): ?><li><code><?= View::e($f) ?></code></li><?php endforeach; ?></ul>
            </div>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($permission !== null): ?>
          <div class="alert alert-danger py-2" style="font-size:.8rem"><i class="bi bi-shield-exclamation"></i> <?= View::e($permission) ?></div>
        <?php endif; ?>
        <?php if ($impersonating): ?>
          <div class="alert alert-warning py-2" style="font-size:.8rem">กำลังสวมสิทธิ์ผู้อื่นอยู่ — เลิกสวมสิทธิ์ก่อนจึงจะอัปเดตได้</div>
        <?php endif; ?>

        <div class="d-flex gap-2 flex-wrap">
          <form method="post" action="<?= Url::to('/admin/update/check') ?>"
                data-busy-overlay="กำลังตรวจหาอัปเดต"
                data-busy-steps="เชื่อมต่อ GitHub|ดึงข้อมูล commit ล่าสุด (git fetch)|เปรียบเทียบกับรุ่นปัจจุบัน">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-outline-primary" <?= $blocked ? 'disabled' : '' ?>><i class="bi bi-search"></i> ตรวจอัปเดต</button>
          </form>
          <form method="post" action="<?= Url::to('/admin/update/run') ?>"
                onsubmit="return confirm('อัปเดตระบบเป็นรุ่นล่าสุดหรือไม่? ไฟล์ที่ถูกแก้บนเซิร์ฟเวอร์จะถูกทับ และ migration ที่ค้างจะถูกรันทันที')"
                data-busy-overlay="กำลังอัปเดตระบบ"
                data-busy-steps="ดึงโค้ดล่าสุด (git fetch)|อัปเดตไฟล์ (git reset --hard)|ล้างแคช OPcache|ปรับโครงสร้างฐานข้อมูล (migration)|บันทึกประวัติการอัปเดต">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-primary" <?= $blocked ? 'disabled' : '' ?>><i class="bi bi-cloud-arrow-down"></i> อัปเดตตอนนี้</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card border-0 shadow-sm" style="border-radius:14px">
    <div class="card-header bg-transparent" style="font-weight:600;font-size:.95rem;padding:14px 18px">ประวัติการอัปเดตจากหน้านี้</div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr style="font-size:.75rem"><th style="padding-left:18px">เมื่อ</th><th>โดย</th><th>รายละเอียด</th></tr>
        </thead>
        <tbody>
          <?php if (!$history): ?><tr><td colspan="3" class="text-center text-body-secondary py-4">ยังไม่เคยอัปเดตจากหน้านี้</td></tr><?php endif; ?>
          <?php foreach ($history as $h): ?>
            <tr style="font-size:.8rem">
              <td style="padding-left:18px;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($h['created_at'])) ?></td>
              <td><?= View::e($h['actor_name'] ?? '—') ?></td>
              <td><code style="white-space:normal"><?= View::e($h['details'] ?? '') ?></code></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
