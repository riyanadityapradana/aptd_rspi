<button type="button" class="aptd-scrim" id="aptdSidebarScrim" aria-label="Tutup navigasi" tabindex="-1" hidden></button>
<aside id="aptdSidebar" class="aptd-sidebar" aria-label="Navigasi aplikasi">
    <div class="aptd-sidebar-head">
        <span class="aptd-brand-logo"><img src="../assets/assets-admin/img/logo1.png?v=20260706" alt="" width="36" height="36"></span>
        <div><strong>APTD RSPI</strong><span>Aplikasi Tarikan Data</span></div>
        <button type="button" class="aptd-sidebar-close" id="aptdSidebarClose" aria-label="Tutup navigasi">&times;</button>
    </div>
    <nav class="aptd-nav" data-module-filter aria-label="Menu aplikasi">
        <label class="aptd-search">
            <span class="glyphicon glyphicon-search" aria-hidden="true"></span>
            <span class="sr-only">Cari menu</span>
            <input type="search" data-module-search placeholder="Cari menu..." autocomplete="off">
        </label>
        <?php if ($canOpenHome): ?>
            <a class="aptd-nav-home" href="main_app.php?page=beranda" data-module-item="Beranda"<?= $page === 'beranda' ? ' aria-current="page"' : '' ?>>
                <span class="glyphicon glyphicon-home" aria-hidden="true"></span> Beranda
            </a>
        <?php endif; ?>
        <?php foreach ($menuSections as $section): ?>
            <?php $sectionCurrent = false; foreach ($section['items'] as $item) { if (aptd_menu_item_is_current($item, $page, $sarprasView ?? null)) { $sectionCurrent = true; break; } } ?>
            <details class="aptd-nav-group" data-module-group<?= $sectionCurrent ? ' open' : '' ?>>
                <summary><span class="glyphicon glyphicon-<?= aptd_shell_html($section['icon']) ?>" aria-hidden="true"></span><?= aptd_shell_html($section['label']) ?></summary>
                <ul>
                    <?php foreach ($section['items'] as $item): ?>
                        <li data-module-item="<?= aptd_shell_html($section['label'] . ' ' . $item['label']) ?>">
                            <a href="<?= aptd_shell_html($item['url'] ?? ('main_app.php?page=' . rawurlencode($item['page']))) ?>"<?= aptd_menu_item_is_current($item, $page, $sarprasView ?? null) ? ' aria-current="page"' : '' ?>><?= aptd_shell_html($item['label']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endforeach; ?>
        <p class="aptd-empty" data-module-empty role="status" hidden>Tidak ada menu yang cocok.</p>
    </nav>
</aside>
