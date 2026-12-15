  </div>
</div>
<script>
  (function () {
    var sidebar = document.getElementById('sidebar');
    var toggleBtn = document.getElementById('sidebarToggleBtn');
    var mobileBtn = document.getElementById('mobileMenuBtn');
    var backdrop = document.getElementById('sidebarBackdrop');

    function setDesktopCollapsed(collapsed) {
      if (!sidebar) return;
      sidebar.classList.toggle('sidebar-collapsed', collapsed);
      sidebar.setAttribute('data-collapsed', collapsed ? 'true' : 'false');
      if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggleBtn.setAttribute('title', collapsed ? 'Buka Sidebar' : 'Tutup / Kecilkan Sidebar');
      }
      try {
        localStorage.setItem('bookhouse_sidebar_collapsed', collapsed ? 'true' : 'false');
      } catch (e) {}
    }

    function setMobileOpen(open) {
      if (!sidebar) return;
      sidebar.classList.toggle('open', open);
      if (backdrop) backdrop.classList.toggle('active', open);
    }

    if (toggleBtn && sidebar) {
      toggleBtn.addEventListener('click', function () {
        if (window.innerWidth <= 767) {
          setMobileOpen(false);
          return;
        }
        var isCollapsed = sidebar.classList.contains('sidebar-collapsed');
        setDesktopCollapsed(!isCollapsed);
      });
    }

    if (mobileBtn && sidebar) {
      mobileBtn.addEventListener('click', function () {
        setMobileOpen(!sidebar.classList.contains('open'));
      });
    }

    if (backdrop) {
      backdrop.addEventListener('click', function () {
        setMobileOpen(false);
      });
    }

    if (sidebar) {
      var navLinks = sidebar.querySelectorAll('.nav-link');
      for (var i = 0; i < navLinks.length; i++) {
        navLinks[i].addEventListener('click', function () {
          if (window.innerWidth <= 767) {
            setMobileOpen(false);
          }
        });
      }
    }

    document.addEventListener('click', function (e) {
      if (!sidebar || !sidebar.classList.contains('open')) return;
      if (!sidebar.contains(e.target) && !e.target.closest('.mobile-menu-btn')) {
        setMobileOpen(false);
      }
    });
  })();
</script>
</body>
</html>
