<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Geçersiz müze kaydı.');
    redirect('index.php');
}

// Seçili müze ve ilişkili ülke, şehir, tür bilgilerini çek
$stmt = $pdo->prepare('
    SELECT
        m.*,
        u.ad AS ulke_adi,
        u.kita AS ulke_kita,
        s.ad AS sehir_adi,
        t.ad AS tur_adi
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    WHERE m.id = :id
');
$stmt->execute([':id' => $id]);
$muze = $stmt->fetch();

if (!$muze) {
    set_flash('error', 'Aradığınız müze kaydı bulunamadı.');
    redirect('index.php');
}

$koordinatVar = ($muze['enlem'] !== null && $muze['boylam'] !== null && $muze['enlem'] !== '' && $muze['boylam'] !== '');

// Harita bağlantıları
$konumSorgu = trim($muze['ad'] . ', ' . $muze['sehir_adi'] . ', ' . $muze['ulke_adi']);
$haritaEmbedUrl = 'https://maps.google.com/maps?q=' . urlencode($konumSorgu) . '&t=&z=15&ie=UTF8&iwloc=&output=embed';

$disHaritaUrl = trim((string) ($muze['harita_url'] ?? ''));
if ($disHaritaUrl === '') {
    $disHaritaUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($konumSorgu);
}

// Haritada göstermek için aynı ülkedeki koordinatlı diğer müzeler
$komsuMuzeler = [];
if ($koordinatVar) {
    $komsuStmt = $pdo->prepare('
        SELECT
            m.id,
            m.ad,
            m.kurulus_yili,
            m.ziyaret_durumu,
            m.enlem,
            m.boylam,
            s.ad AS sehir_adi,
            t.ad AS tur_adi
        FROM muzeler m
        INNER JOIN sehirler s ON s.id = m.sehir_id
        INNER JOIN turler t ON t.id = m.tur_id
        WHERE m.ulke_id = :ulke_id
          AND m.id != :id
          AND m.enlem IS NOT NULL
          AND m.boylam IS NOT NULL
    ');
    $komsuStmt->execute([
        ':ulke_id' => (int) $muze['ulke_id'],
        ':id'      => $id,
    ]);
    $komsuMuzeler = $komsuStmt->fetchAll();
}

// 1. İlişkili Bölüm: Aynı Ülkedeki Diğer Müzeler (önce aynı şehirdekiler)
$ayniUlkeStmt = $pdo->prepare('
    SELECT
        m.*,
        u.ad AS ulke_adi,
        s.ad AS sehir_adi,
        t.ad AS tur_adi
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    WHERE m.ulke_id = ? AND m.id != ?
    ORDER BY (m.sehir_id = ?) DESC, m.kurulus_yili ASC, m.id ASC
    LIMIT 3
');
$ayniUlkeStmt->execute([(int) $muze['ulke_id'], $id, (int) $muze['sehir_id']]);
$ayniUlkeMuzeleri = $ayniUlkeStmt->fetchAll();

// 2. İlişkili Bölüm: Aynı Türdeki Diğer Müzeler (yukarıdakileri tekrar etmeden, farklı ülkeleri öne alarak)
$haricIdler = [$id];
foreach ($ayniUlkeMuzeleri as $m) {
    $haricIdler[] = (int) $m['id'];
}
$placeholders = implode(',', array_fill(0, count($haricIdler), '?'));

$ayniTurStmt = $pdo->prepare("
    SELECT
        m.*,
        u.ad AS ulke_adi,
        s.ad AS sehir_adi,
        t.ad AS tur_adi
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    WHERE m.tur_id = ?
      AND m.id NOT IN ({$placeholders})
    ORDER BY (m.ulke_id != ?) DESC, m.kurulus_yili ASC, m.id ASC
    LIMIT 3
");
$ayniTurParams = array_merge([(int) $muze['tur_id']], $haricIdler, [(int) $muze['ulke_id']]);
$ayniTurStmt->execute($ayniTurParams);
$ayniTurMuzeleri = $ayniTurStmt->fetchAll();

$navCounts = get_nav_counts($pdo);
$pageTitle = $muze['ad'];
$activeNav = 'muzeler';

require __DIR__ . '/includes/header.php';
?>

<?php if ($koordinatVar): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<?php endif; ?>

<div class="page-header">
    <div>
        <div style="margin-bottom: 10px;">
            <a href="index.php" class="btn btn-secondary btn-sm">&larr; Kataloğa Dön</a>
        </div>
        <h1><?= e($muze['ad']) ?></h1>
        <p class="page-subtitle">
            <?= e($muze['sehir_adi']) ?>, <?= e($muze['ulke_adi']) ?>
            <?= $muze['ulke_kita'] !== '' ? ' (' . e($muze['ulke_kita']) . ')' : '' ?>
        </p>
    </div>
    <div class="actions-wrap">
        <a href="index.php?islem=duzenle&id=<?= (int) $muze['id'] ?>" class="btn btn-secondary">Kaydı Düzenle</a>
        <a href="<?= e($disHaritaUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
            Google Haritalar'da Aç &nearr;
        </a>
    </div>
</div>

<div class="detail-layout">
    <!-- Sol Sütun: Arşiv Künye Bilgileri -->
    <section class="card" aria-label="Müze künye bilgileri">
        <div class="card-header">
            <h2>Arşiv Künyesi (#<?= str_pad((string) (int) $muze['id'], 3, '0', STR_PAD_LEFT) ?>)</h2>
            <span class="pill <?= $muze['ziyaret_durumu'] === 'Açık' ? 'pill-open' : 'pill-neutral' ?>">
                <?= e($muze['ziyaret_durumu']) ?>
            </span>
        </div>
        <div class="card-body" style="padding: 0;">
            <table>
                <tbody>
                    <tr>
                        <th style="width: 36%; border-bottom: 1px solid var(--border);">Müze Adı</th>
                        <td><strong><?= e($muze['ad']) ?></strong></td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Ülke</th>
                        <td>
                            <a href="index.php?ulke_id=<?= (int) $muze['ulke_id'] ?>" style="color: var(--primary); font-weight: 600;">
                                <?= e($muze['ulke_adi']) ?>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Şehir</th>
                        <td>
                            <a href="index.php?sehir_id=<?= (int) $muze['sehir_id'] ?>" class="pill pill-neutral" style="text-decoration: none;">
                                <?= e($muze['sehir_adi']) ?>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Müze Türü</th>
                        <td>
                            <a href="index.php?tur_id=<?= (int) $muze['tur_id'] ?>" class="pill" style="text-decoration: none;">
                                <?= e($muze['tur_adi']) ?>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Kuruluş Yılı</th>
                        <td><?= $muze['kurulus_yili'] ? e($muze['kurulus_yili']) : 'Belirtilmemiş' ?></td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Koordinatlar</th>
                        <td class="detail-coords">
                            <?php if ($koordinatVar): ?>
                                <?= number_format((float) $muze['enlem'], 4, '.', '') ?>, <?= number_format((float) $muze['boylam'], 4, '.', '') ?>
                            <?php else: ?>
                                Belirtilmemiş
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th style="border-bottom: 1px solid var(--border);">Kayıt Tarihi</th>
                        <td class="text-muted"><?= e($muze['olusturma_tarihi']) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="card-body" style="border-top: 2px solid var(--border-ink); background-color: #f6f1e7;">
            <label>Açıklama ve Notlar</label>
            <p style="margin: 6px 0 0; color: var(--text); line-height: 1.65;">
                <?= $muze['aciklama'] !== '' ? nl2br(e($muze['aciklama'])) : 'Bu müze için henüz detaylı açıklama eklenmemiş.' ?>
            </p>
        </div>
    </section>

    <!-- Sağ Sütun: Leaflet.js Etkileşimli Harita -->
    <section class="card" aria-label="Müze harita konumu">
        <div class="card-header">
            <h2>Harita Konumu</h2>
            <div class="actions-wrap">
                <span class="text-muted"><?= e($muze['sehir_adi']) ?> / <?= e($muze['ulke_adi']) ?></span>
                <?php if ($koordinatVar): ?>
                    <button type="button" id="center-detail-map" class="btn btn-secondary btn-sm">Müzeye Odaklan</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="map-wrapper">
            <?php if ($koordinatVar): ?>
                <div id="detail-map"></div>
            <?php else: ?>
                <div style="border: 2px solid var(--border-ink); background-color: #e6dccb; line-height: 0;">
                    <iframe
                        src="<?= e($haritaEmbedUrl) ?>"
                        width="100%"
                        height="430"
                        style="border: 0; filter: sepia(16%) contrast(98%);"
                        allowfullscreen=""
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        title="<?= e($muze['ad']) ?> Harita Konumu">
                    </iframe>
                </div>
            <?php endif; ?>
        </div>
        <div class="map-legend-bar">
            <div class="legend-items">
                <span class="legend-item">
                    <span class="legend-swatch swatch-open" aria-hidden="true"></span> Seçili Müze
                </span>
                <?php if (!empty($komsuMuzeler)): ?>
                    <span class="legend-item">
                        <span class="legend-swatch swatch-cluster" aria-hidden="true"></span>
                        <?= e($muze['ulke_adi']) ?> İçindeki Diğer Müzeler (<?= count($komsuMuzeler) ?>)
                    </span>
                <?php endif; ?>
            </div>
            <a href="<?= e($disHaritaUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                Yol Tarifi &nearr;
            </a>
        </div>
    </section>
</div>

<!-- İlişkili Bölüm 1: Aynı Ülkedeki Diğer Müzeler -->
<?php if (!empty($ayniUlkeMuzeleri)): ?>
    <section class="card" aria-label="Aynı ülkedeki diğer müzeler">
        <div class="card-header">
            <h2><?= e($muze['ulke_adi']) ?> İçindeki Diğer Müzeler</h2>
            <a href="index.php?ulke_id=<?= (int) $muze['ulke_id'] ?>" class="btn btn-secondary btn-sm">
                Tümünü Gör &rarr;
            </a>
        </div>
        <div class="catalog-grid">
            <?php foreach ($ayniUlkeMuzeleri as $iliskili): ?>
                <article class="catalog-card">
                    <div class="catalog-card-top">
                        <span class="catalog-card-id">Kayıt No. #<?= str_pad((string) (int) $iliskili['id'], 3, '0', STR_PAD_LEFT) ?></span>
                        <span class="pill <?= $iliskili['ziyaret_durumu'] === 'Açık' ? 'pill-open' : 'pill-neutral' ?>">
                            <?= e($iliskili['ziyaret_durumu']) ?>
                        </span>
                    </div>
                    <div class="catalog-card-body">
                        <h3 class="catalog-card-title">
                            <a href="muze_detay.php?id=<?= (int) $iliskili['id'] ?>"><?= e($iliskili['ad']) ?></a>
                        </h3>
                        <div class="catalog-card-tags">
                            <a href="index.php?tur_id=<?= (int) $iliskili['tur_id'] ?>" class="pill" style="text-decoration:none;">
                                <?= e($iliskili['tur_adi']) ?>
                            </a>
                            <a href="index.php?sehir_id=<?= (int) $iliskili['sehir_id'] ?>" class="pill pill-neutral" style="text-decoration:none;">
                                <?= e($iliskili['sehir_adi']) ?>
                            </a>
                        </div>
                        <?php if ($iliskili['aciklama'] !== ''): ?>
                            <p class="catalog-card-desc"><?= e($iliskili['aciklama']) ?></p>
                        <?php endif; ?>
                        <div class="catalog-card-meta">
                            <span><?= e($iliskili['ulke_adi']) ?></span>
                            <span>Kuruluş: <strong><?= e($iliskili['kurulus_yili'] ?? '—') ?></strong></span>
                        </div>
                    </div>
                    <div class="catalog-card-footer">
                        <a href="muze_detay.php?id=<?= (int) $iliskili['id'] ?>" class="btn btn-primary btn-sm">Detayı İncele &rarr;</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<!-- İlişkili Bölüm 2: Aynı Türdeki Diğer Müzeler -->
<?php if (!empty($ayniTurMuzeleri)): ?>
    <section class="card" aria-label="Aynı türdeki diğer müzeler">
        <div class="card-header">
            <h2>Benzer Türde Diğer Müzeler (<?= e($muze['tur_adi']) ?>)</h2>
            <a href="index.php?tur_id=<?= (int) $muze['tur_id'] ?>" class="btn btn-secondary btn-sm">
                Tümünü Gör &rarr;
            </a>
        </div>
        <div class="catalog-grid">
            <?php foreach ($ayniTurMuzeleri as $iliskili): ?>
                <article class="catalog-card">
                    <div class="catalog-card-top">
                        <span class="catalog-card-id">Kayıt No. #<?= str_pad((string) (int) $iliskili['id'], 3, '0', STR_PAD_LEFT) ?></span>
                        <span class="pill <?= $iliskili['ziyaret_durumu'] === 'Açık' ? 'pill-open' : 'pill-neutral' ?>">
                            <?= e($iliskili['ziyaret_durumu']) ?>
                        </span>
                    </div>
                    <div class="catalog-card-body">
                        <h3 class="catalog-card-title">
                            <a href="muze_detay.php?id=<?= (int) $iliskili['id'] ?>"><?= e($iliskili['ad']) ?></a>
                        </h3>
                        <div class="catalog-card-tags">
                            <a href="index.php?tur_id=<?= (int) $iliskili['tur_id'] ?>" class="pill" style="text-decoration:none;">
                                <?= e($iliskili['tur_adi']) ?>
                            </a>
                            <a href="index.php?sehir_id=<?= (int) $iliskili['sehir_id'] ?>" class="pill pill-neutral" style="text-decoration:none;">
                                <?= e($iliskili['sehir_adi']) ?>
                            </a>
                        </div>
                        <?php if ($iliskili['aciklama'] !== ''): ?>
                            <p class="catalog-card-desc"><?= e($iliskili['aciklama']) ?></p>
                        <?php endif; ?>
                        <div class="catalog-card-meta">
                            <span><?= e($iliskili['ulke_adi']) ?></span>
                            <span>Kuruluş: <strong><?= e($iliskili['kurulus_yili'] ?? '—') ?></strong></span>
                        </div>
                    </div>
                    <div class="catalog-card-footer">
                        <a href="muze_detay.php?id=<?= (int) $iliskili['id'] ?>" class="btn btn-primary btn-sm">Detayı İncele &rarr;</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($koordinatVar): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
    (function () {
        const seciliMuze = <?= json_encode([
            'id'             => (int) $muze['id'],
            'ad'             => $muze['ad'],
            'sehir_adi'      => $muze['sehir_adi'],
            'ulke_adi'       => $muze['ulke_adi'],
            'tur_adi'        => $muze['tur_adi'],
            'ziyaret_durumu' => $muze['ziyaret_durumu'],
            'enlem'          => (float) $muze['enlem'],
            'boylam'         => (float) $muze['boylam'],
        ], JSON_UNESCAPED_UNICODE) ?>;

        const komsuMuzeler = <?= json_encode($komsuMuzeler, JSON_UNESCAPED_UNICODE) ?>;

        function htmlEscape(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        const map = L.map('detail-map', {
            center: [seciliMuze.enlem, seciliMuze.boylam],
            zoom: 15,
            minZoom: 2
        });

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19
        }).addTo(map);

        // Aynı ülkedeki diğer müzeler (ikincil iğne)
        komsuMuzeler.forEach(m => {
            const lat = parseFloat(m.enlem);
            const lng = parseFloat(m.boylam);
            if (Number.isNaN(lat) || Number.isNaN(lng)) return;

            const icon = L.divIcon({
                className: 'vintage-pin-nearby',
                iconSize: [12, 12],
                iconAnchor: [6, 6],
                popupAnchor: [0, -7]
            });

            const popupHtml = `
                <div class="map-popup-title">${htmlEscape(m.ad)}</div>
                <div class="map-popup-meta">${htmlEscape(m.sehir_adi)} &middot; ${htmlEscape(m.tur_adi)}</div>
                <div class="map-popup-footer">
                    <span class="pill ${m.ziyaret_durumu === 'Açık' ? 'pill-open' : 'pill-neutral'}">${htmlEscape(m.ziyaret_durumu)}</span>
                    <a href="muze_detay.php?id=${parseInt(m.id, 10)}" class="btn btn-primary btn-sm">İncele &rarr;</a>
                </div>
            `;

            L.marker([lat, lng], { icon }).addTo(map).bindPopup(popupHtml);
        });

        // Seçili müze (ana vurgulu iğne)
        const activeIcon = L.divIcon({
            className: 'vintage-pin-active',
            iconSize: [20, 20],
            iconAnchor: [10, 10],
            popupAnchor: [0, -11]
        });

        const activePopup = `
            <div class="map-popup-title">${htmlEscape(seciliMuze.ad)}</div>
            <div class="map-popup-meta">${htmlEscape(seciliMuze.sehir_adi)}, ${htmlEscape(seciliMuze.ulke_adi)} &middot; ${htmlEscape(seciliMuze.tur_adi)}</div>
        `;

        const activeMarker = L.marker([seciliMuze.enlem, seciliMuze.boylam], {
            icon: activeIcon,
            zIndexOffset: 1000
        }).addTo(map).bindPopup(activePopup).openPopup();

        const centerBtn = document.getElementById('center-detail-map');
        if (centerBtn) {
            centerBtn.addEventListener('click', () => {
                map.flyTo([seciliMuze.enlem, seciliMuze.boylam], 15, { duration: 0.7 });
                activeMarker.openPopup();
            });
        }
    })();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>