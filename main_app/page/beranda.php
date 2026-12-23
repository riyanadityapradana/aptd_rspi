<?php
require_once dirname(__DIR__, 2) . '/config/akses.php';
aptd_guard_direct_report_request();
$moduleSections = $menuSections ?? aptd_visible_menu_sections($_SESSION['level'] ?? '');
?>
<section class="aptd-directory" data-module-filter aria-labelledby="aptdDirectoryTitle">
    <div class="aptd-directory-head">
        <div>
            <h1 id="aptdDirectoryTitle">Direktori Modul</h1>
            <p>Temukan laporan dan modul berdasarkan layanan.</p>
        </div>
        <?php if ($moduleSections): ?>
            <label class="aptd-search aptd-directory-search">
                <span class="glyphicon glyphicon-search" aria-hidden="true"></span>
                <span class="sr-only">Cari modul</span>
                <input type="search" data-module-search placeholder="Cari nama modul atau layanan..." autocomplete="off">
            </label>
        <?php endif; ?>
    </div>
    <?php foreach ($moduleSections as $sectionKey => $section): ?>
        <section class="aptd-directory-group" data-section="<?= aptd_shell_html($sectionKey) ?>" data-module-group>
            <h2>
                <span class="aptd-category-icon glyphicon glyphicon-<?= aptd_shell_html($section['icon']) ?>" aria-hidden="true"></span>
                <?= aptd_shell_html($section['label']) ?>
            </h2>
            <div class="aptd-module-list">
                <?php foreach ($section['items'] as $item): ?>
                    <a class="aptd-module" href="<?= aptd_shell_html($item['url'] ?? ('main_app.php?page=' . rawurlencode($item['page']))) ?>" data-module-item="<?= aptd_shell_html($section['label'] . ' ' . $item['label']) ?>">
                        <span class="aptd-module-label"><?= aptd_shell_html($item['label']) ?></span>
                        <span class="aptd-module-arrow glyphicon glyphicon-chevron-right" aria-hidden="true"></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <p class="aptd-empty" data-module-empty role="status"<?= $moduleSections ? ' hidden' : '' ?>><?= $moduleSections ? 'Tidak ada modul yang cocok.' : 'Belum ada modul yang tersedia untuk akun Anda.' ?></p>
</section>
