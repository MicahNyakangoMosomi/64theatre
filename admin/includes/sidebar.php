<?php
$activeAdminPage = $activeAdminPage ?? 'overview';
?>
<aside class="admin-sidebar">
  <a class="sidebar-brand" href="../index.php"><img src="../user/assets/images/logo-2.png" alt="Hark Angel Films"><span>HARK ANGEL<br><b>ADMIN STUDIO</b></span></a>
  <span class="sidebar-label">WORKSPACE</span>
  <a class="sidebar-link <?= $activeAdminPage === 'overview' ? 'active' : '' ?>" href="admin-dashboard.php"><span>▦</span> Overview</a>
  <span class="sidebar-label sidebar-section-label">EVENTS</span>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'events' ? 'active' : '' ?>" href="events.php"><span>◷</span> Events</a>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'add-event' ? 'active' : '' ?>" href="add-event.php"><span>＋</span> Add event</a>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'event-reports' ? 'active' : '' ?>" href="event-reports.php"><span>▤</span> Event reports</a>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'purchases' ? 'active' : '' ?>" href="purchases.php"><span>$</span> Purchases</a>
  <span class="sidebar-label sidebar-section-label">STORIES IN MOTION</span>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'productions' ? 'active' : '' ?>" href="productions.php"><span>▶</span> Productions</a>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'add-production' ? 'active' : '' ?>" href="add-production.php"><span>＋</span> Add film</a>
  <span class="sidebar-label sidebar-section-label">TEAM</span>
  <a class="sidebar-link sidebar-sublink <?= $activeAdminPage === 'admins' ? 'active' : '' ?>" href="admins.php"><span>◉</span> Admins &amp; log</a>
  <div class="sidebar-bottom"><span class="online-dot"></span> Admin workspace <a href="logout.php">Sign out ↗</a></div>
</aside>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.admin-success').forEach(notice => {
      notice.classList.add('admin-success-dismissible');
      notice.setAttribute('aria-live', 'polite');
      const close = document.createElement('button');
      close.type = 'button';
      close.className = 'admin-notice-close';
      close.setAttribute('aria-label', 'Dismiss notification');
      close.textContent = '×';
      close.addEventListener('click', () => notice.remove());
      notice.append(close);
      window.setTimeout(() => notice.remove(), 5000);
    });
  });
</script>
