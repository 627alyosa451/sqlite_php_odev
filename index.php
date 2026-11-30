<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$pdo = get_db();

// Rastgele Müze Keşfet yönlendirmesi
if (($_GET['islem'] ?? '') === 'rastgele') {
    $randomId = $pdo->query('SELECT id FROM muzeler ORDER BY RANDOM() LIMIT 1')->fetchColumn();
    if ($randomId) {
        redirect('muze_detay.php?id=' . (int) $randomId);
    }
    set_flash('info', 'Katalogda henüz keşfedilecek müze kaydı bulunmuyor.');
    redirect('index.php');
}

// POST İşlemleri: Ekleme, Güncelleme, Silme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
        redirect('index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'ekle' || $action === 'guncelle') {
        $id            = (int) ($_POST['id'] ?? 0);
        $ad            = trim((string) ($_POST['ad'] ?? ''));
        $ulkeId        = (int) ($_POST['ulke_id'] ?? 0);
        $sehirId       = (int) ($_POST['sehir_id'] ?? 0);
        $turId         = (int) ($_POST['tur_id'] ?? 0);
        $kurulusYili   = trim((string) ($_POST['kurulus_yili'] ?? '')) !== '' ? (int) $_POST['kurulus_yili'] : null;
        $ziyaretDurumu = trim((string) ($_POST['ziyaret_durumu'] ?? 'Açık'));
        $haritaUrl     = trim((string) ($_POST['harita_url'] ?? ''));
        $enlemRaw      = trim((string) ($_POST['enlem'] ?? ''));
        $boylamRaw     = trim((string) ($_POST['boylam'] ?? ''));
        $enlem         = $enlemRaw !== '' ? (float) str_replace(',', '.', $enlemRaw) : null;
        $boylam        = $boylamRaw !== '' ? (float) str_replace(',', '.', $boylamRaw) : null;
        $aciklama      = trim((string) ($_POST['aciklama'] ?? ''));

        if ($ad === '' || $ulkeId <= 0 || $sehirId <= 0 || $turId <= 0) {
            set_flash('error', 'Müze adı, ülke, şehir ve tür alanları zorunludur.');
            redirect($action === 'guncelle' ? 'index.php?islem=duzenle&id=' . $id : 'index.php?islem=ekle');
        }

        if ($haritaUrl === '') {
            $konumStmt = $pdo->prepare('
                SELECT
                    (SELECT ad FROM sehirler WHERE id = :sehir_id) AS sehir_adi,
                    (SELECT ad FROM ulkeler WHERE id = :ulke_id) AS ulke_adi
            ');
            $konumStmt->execute([':sehir_id' => $sehirId, ':ulke_id' => $ulkeId]);
            $konum = $konumStmt->fetch();
            $sorguMetni = trim($ad . ' ' . ($konum['sehir_adi'] ?? '') . ' ' . ($konum['ulke_adi'] ?? ''));
            $haritaUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($sorguMetni);
        }

        try {
            if ($action === 'ekle') {
                $stmt = $pdo->prepare("
                    INSERT INTO muzeler (ad, kurulus_yili, ziyaret_durumu, harita_url, enlem, boylam, aciklama, ulke_id, sehir_id, tur_id)
                    VALUES (:ad, :kurulus_yili, :ziyaret_durumu, :harita_url, :enlem, :boylam, :aciklama, :ulke_id, :sehir_id, :tur_id)
                ");
                $stmt->execute([
                    ':ad'             => $ad,
                    ':kurulus_yili'   => $kurulusYili,
                    ':ziyaret_durumu' => $ziyaretDurumu,
                    ':harita_url'     => $haritaUrl,
                    ':enlem'          => $enlem,
                    ':boylam'         => $boylam,
                    ':aciklama'       => $aciklama,
                    ':ulke_id'        => $ulkeId,
                    ':sehir_id'       => $sehirId,
                    ':tur_id'         => $turId,
                ]);
                set_flash('success', '"' . $ad . '" kataloğa eklendi.');
            } else {
                $stmt = $pdo->prepare("
                    UPDATE muzeler
                    SET ad = :ad,
                        kurulus_yili = :kurulus_yili,
                        ziyaret_durumu = :ziyaret_durumu,
                        harita_url = :harita_url,
                        enlem = :enlem,
                        boylam = :boylam,
                        aciklama = :aciklama,
                        ulke_id = :ulke_id,
                        sehir_id = :sehir_id,
                        tur_id = :tur_id
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':id'             => $id,
                    ':ad'             => $ad,
                    ':kurulus_yili'   => $kurulusYili,
                    ':ziyaret_durumu' => $ziyaretDurumu,
                    ':harita_url'     => $haritaUrl,
                    ':enlem'          => $enlem,
                    ':boylam'         => $boylam,
                    ':aciklama'       => $aciklama,
                    ':ulke_id'        => $ulkeId,
                    ':sehir_id'       => $sehirId,
                    ':tur_id'         => $turId,
                ]);
                set_flash('success', '"' . $ad . '" güncellendi.');
            }
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                set_flash('error', '"' . $ad . '" adlı müze zaten kayıtlı.');
            } else {
                set_flash('error', 'Kayıt sırasında bir veritabanı hatası oluştu: ' . $e->getMessage());
            }
            redirect($action === 'guncelle' ? 'index.php?islem=duzenle&id=' . $id : 'index.php?islem=ekle');
        }

        redirect('index.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT ad FROM muzeler WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $muze = $stmt->fetch();

        if ($muze) {
            $del = $pdo->prepare('DELETE FROM muzeler WHERE id = :id');
            $del->execute([':id' => $id]);
            set_flash('success', '"' . $muze['ad'] . '" silindi.');
        } else {
            set_flash('error', 'Silinecek müze bulunamadı.');
        }
        redirect('index.php');
    }
}

// Dropdown listeleri
$ulkeler  = $pdo->query('SELECT id, ad FROM ulkeler ORDER BY ad ASC')->fetchAll();
$sehirler = $pdo->query('
    SELECT s.id, s.ad, s.ulke_adi, u.id AS ulke_id
    FROM sehirler s
    LEFT JOIN ulkeler u ON tr_lower(u.ad) = tr_lower(s.ulke_adi)
    ORDER BY s.ad ASC
')->fetchAll();
$turler   = $pdo->query('SELECT id, ad FROM turler ORDER BY ad ASC')->fetchAll();

// Hızlı keşif şeridi için dinamik ID'ler
$turkiyeId = 0;
foreach ($ulkeler as $u) {
    if (tr_lower((string) $u['ad']) === 'türkiye') {
        $turkiyeId = (int) $u['id'];
        break;
    }
}
$arkeolojiId = 0;
foreach ($turler as $t) {
    if (tr_lower((string) $t['ad']) === 'arkeoloji') {
        $arkeolojiId = (int) $t['id'];
        break;
    }
}

// Arama çubuğunda ülke/şehir seçimine göre mevcut türleri daraltmak için
$filtreKombinasyonlari = $pdo->query('
    SELECT DISTINCT ulke_id, sehir_id, tur_id
    FROM muzeler
')->fetchAll();

// Form modu
$islem      = (string) ($_GET['islem'] ?? '');
$editMuseum = null;
if ($islem === 'duzenle') {
    $editId = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM muzeler WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $editMuseum = $stmt->fetch() ?: null;
    if (!$editMuseum) {
        set_flash('error', 'Düzenlenecek müze bulunamadı.');
        redirect('index.php');
    }
}
$showForm = ($islem === 'ekle' || $editMuseum !== null);

// Arama, Filtreleme ve Sıralama parametreleri
$q           = trim((string) ($_GET['q'] ?? ''));
$filterUlke  = (int) ($_GET['ulke_id'] ?? 0);
$filterSehir = (int) ($_GET['sehir_id'] ?? 0);
$filterTur   = (int) ($_GET['tur_id'] ?? 0);
$filterDurum = trim((string) ($_GET['durum'] ?? ''));
if (!in_array($filterDurum, ['acik', 'bakimda_kapali'], true)) {
    $filterDurum = '';
}
$sirala      = (string) ($_GET['sirala'] ?? 'id_desc');
$filtreAktif = ($q !== '' || $filterUlke > 0 || $filterSehir > 0 || $filterTur > 0 || $filterDurum !== '');

$siralaSecenekleri = [
    'id_desc'      => ['label' => 'Son Eklenenler',    'sql' => 'm.id DESC'],
    'ad_asc'       => ['label' => 'İsme Göre (A–Z)',   'sql' => 'tr_lower(m.ad) ASC'],
    'ad_desc'      => ['label' => 'İsme Göre (Z–A)',   'sql' => 'tr_lower(m.ad) DESC'],
    'kurulus_asc'  => ['label' => 'En Eski Kuruluş',   'sql' => '(m.kurulus_yili IS NULL), m.kurulus_yili ASC, tr_lower(m.ad) ASC'],
    'kurulus_desc' => ['label' => 'En Yeni Kuruluş',   'sql' => '(m.kurulus_yili IS NULL), m.kurulus_yili DESC, tr_lower(m.ad) ASC'],
];
if (!isset($siralaSecenekleri[$sirala])) {
    $sirala = 'id_desc';
}
$orderBySql = $siralaSecenekleri[$sirala]['sql'];

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        tr_lower(m.ad) LIKE :q
        OR tr_lower(m.aciklama) LIKE :q
        OR tr_lower(m.ziyaret_durumu) LIKE :q
        OR tr_lower(u.ad) LIKE :q
        OR tr_lower(s.ad) LIKE :q
        OR tr_lower(t.ad) LIKE :q
    )";
    $params[':q'] = '%' . tr_lower($q) . '%';
}
if ($filterUlke > 0) {
    $where[] = 'm.ulke_id = :ulke_id';
    $params[':ulke_id'] = $filterUlke;
}
if ($filterSehir > 0) {
    $where[] = 'm.sehir_id = :sehir_id';
    $params[':sehir_id'] = $filterSehir;
}
if ($filterTur > 0) {
    $where[] = 'm.tur_id = :tur_id';
    $params[':tur_id'] = $filterTur;
}
if ($filterDurum === 'acik') {
    $where[] = "m.ziyaret_durumu = 'Açık'";
} elseif ($filterDurum === 'bakimda_kapali') {
    $where[] = "m.ziyaret_durumu != 'Açık'";
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Harita için filtrelenmiş TÜM müzeleri çek (sayfalama olmadan)
$mapWhere    = $where;
$mapWhere[]  = 'm.enlem IS NOT NULL';
$mapWhere[]  = 'm.boylam IS NOT NULL';
$mapWhereSql = 'WHERE ' . implode(' AND ', $mapWhere);

$mapStmt = $pdo->prepare("
    SELECT
        m.id,
        m.ad,
        m.kurulus_yili,
        m.ziyaret_durumu,
        m.enlem,
        m.boylam,
        u.ad AS ulke_adi,
        s.ad AS sehir_adi,
        t.ad AS tur_adi
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    {$mapWhereSql}
");
$mapStmt->execute($params);
$haritaMuzeleri = $mapStmt->fetchAll();

// Sayfalama (15 kayıt = 3 sütunlu kart düzeninde tam 5 satır)
$perPage   = 15;
$page      = max(1, (int) ($_GET['sayfa'] ?? 1));
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    {$whereSql}
");
$countStmt->execute($params);
$totalFiltered = (int) $countStmt->fetchColumn();
$totalPages    = max(1, (int) ceil($totalFiltered / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Müze listesi sorgusu
$listStmt = $pdo->prepare("
    SELECT
        m.*,
        u.ad AS ulke_adi,
        s.ad AS sehir_adi,
        t.ad AS tur_adi
    FROM muzeler m
    INNER JOIN ulkeler u ON u.id = m.ulke_id
    INNER JOIN sehirler s ON s.id = m.sehir_id
    INNER JOIN turler t ON t.id = m.tur_id
    {$whereSql}
    ORDER BY {$orderBySql}
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $listStmt->bindValue($key, $val);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$muzeler = $listStmt->fetchAll();

$navCounts = get_nav_counts($pdo);
$pageTitle = 'Müzeler';
$activeNav = 'muzeler';

require __DIR__ . '/includes/header.php';
?>

<!-- Leaflet.js & MarkerCluster Harita Kütüphaneleri -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />

<div class="page-header">
    <div>
        <h1>Dünya Müze Kataloğu</h1>
        <p class="page-subtitle">Harita ve arama panelinden müzeleri filtreleyin, arşiv kayıtlarını inceleyin veya yeni müze ekleyin.</p>
    </div>
    <div>
        <?php if ($showForm): ?>
            <a href="index.php" class="btn btn-secondary">Formu Kapat</a>
        <?php else: ?>
            <a href="index.php?islem=ekle" class="btn btn-primary">+ Yeni Müze Ekle</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($showForm): ?>
    <section class="card" aria-label="Müze formu">
        <div class="card-header">
            <h2><?= $editMuseum ? 'Müze Düzenle (#' . (int) $editMuseum['id'] . ')' : 'Yeni Müze Ekle' ?></h2>
            <a href="index.php" class="btn btn-secondary btn-sm">İptal</a>
        </div>
        <div class="card-body">
            <form method="post" action="index.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editMuseum ? 'guncelle' : 'ekle' ?>">
                <?php if ($editMuseum): ?>
                    <input type="hidden" name="id" value="<?= (int) $editMuseum['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="ad">Müze Adı *</label>
                        <input type="text" id="ad" name="ad" required maxlength="200"
                               value="<?= e($editMuseum['ad'] ?? '') ?>" placeholder="Örn: Anadolu Medeniyetleri Müzesi">
                    </div>

                    <div class="form-group">
                        <label for="ulke_id">Ülke *</label>
                        <select id="ulke_id" name="ulke_id" required>
                            <option value="">Ülke seçin...</option>
                            <?php foreach ($ulkeler as $ulke): ?>
                                <option value="<?= (int) $ulke['id'] ?>"
                                    <?= ((int) ($editMuseum['ulke_id'] ?? 0) === (int) $ulke['id']) ? 'selected' : '' ?>>
                                    <?= e($ulke['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="sehir_id">Şehir *</label>
                        <select id="sehir_id" name="sehir_id" required>
                            <option value="">Şehir seçin...</option>
                            <?php foreach ($sehirler as $sehir): ?>
                                <option value="<?= (int) $sehir['id'] ?>"
                                        data-ulke-id="<?= (int) ($sehir['ulke_id'] ?? 0) ?>"
                                        <?= ((int) ($editMuseum['sehir_id'] ?? 0) === (int) $sehir['id']) ? 'selected' : '' ?>>
                                    <?= e($sehir['ad']) ?><?= $sehir['ulke_adi'] ? ' (' . e($sehir['ulke_adi']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="tur_id">Müze Türü *</label>
                        <select id="tur_id" name="tur_id" required>
                            <option value="">Tür seçin...</option>
                            <?php foreach ($turler as $tur): ?>
                                <option value="<?= (int) $tur['id'] ?>"
                                    <?= ((int) ($editMuseum['tur_id'] ?? 0) === (int) $tur['id']) ? 'selected' : '' ?>>
                                    <?= e($tur['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="kurulus_yili">Kuruluş Yılı</label>
                        <input type="number" id="kurulus_yili" name="kurulus_yili" min="1000" max="2100"
                               value="<?= e($editMuseum['kurulus_yili'] ?? '') ?>" placeholder="Örn: 1921">
                    </div>

                    <div class="form-group">
                        <label for="ziyaret_durumu">Ziyaret Durumu</label>
                        <select id="ziyaret_durumu" name="ziyaret_durumu">
                            <?php $seciliDurum = $editMuseum['ziyaret_durumu'] ?? 'Açık'; ?>
                            <option value="Açık" <?= $seciliDurum === 'Açık' ? 'selected' : '' ?>>Açık</option>
                            <option value="Bakımda" <?= $seciliDurum === 'Bakımda' ? 'selected' : '' ?>>Bakımda</option>
                            <option value="Kapalı" <?= $seciliDurum === 'Kapalı' ? 'selected' : '' ?>>Kapalı</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="enlem">Enlem (Latitude)</label>
                        <input type="text" id="enlem" name="enlem"
                               value="<?= e($editMuseum['enlem'] ?? '') ?>" placeholder="Örn: 39.9383">
                    </div>

                    <div class="form-group">
                        <label for="boylam">Boylam (Longitude)</label>
                        <input type="text" id="boylam" name="boylam"
                               value="<?= e($editMuseum['boylam'] ?? '') ?>" placeholder="Örn: 32.8619">
                    </div>

                    <div class="form-group full-width">
                        <label for="harita_url">Harita Konum Bağlantısı (URL)</label>
                        <input type="url" id="harita_url" name="harita_url" maxlength="500"
                               value="<?= e($editMuseum['harita_url'] ?? '') ?>"
                               placeholder="Boş bırakırsanız müze adına göre otomatik Google Haritalar linki oluşturulur">
                    </div>

                    <div class="form-group full-width">
                        <label for="aciklama">Kısa Açıklama</label>
                        <textarea id="aciklama" name="aciklama" placeholder="Müze hakkında kısa bilgi..."><?= e($editMuseum['aciklama'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $editMuseum ? 'Değişiklikleri Kaydet' : 'Müzeyi Kaydet' ?>
                    </button>
                    <a href="index.php" class="btn btn-secondary">Vazgeç</a>
                </div>
            </form>
        </div>
    </section>
<?php endif; ?>

<!-- Birleşik Atlas + Arama ve Filtreleme Paneli -->
<section class="card atlas-panel" id="atlas-section" aria-label="Atlas ve katalog arama">
    <div class="card-header">
        <h2>Katalog Arama ve Dünya Haritası</h2>
        <div class="actions-wrap">
            <span class="text-muted">Haritada <strong><?= count($haritaMuzeleri) ?></strong> müze</span>
            <button type="button" id="reset-map-btn" class="btn btn-secondary btn-sm">Dünyaya Sıfırla</button>
            <button type="button" id="toggle-map-btn" class="btn btn-secondary btn-sm">Haritayı Gizle</button>
        </div>
    </div>

    <!-- Haritaya Bitişik Arama Şeridi -->
    <div class="atlas-search-bar">
        <form method="get" action="index.php" class="filter-bar">
            <?php if ($sirala !== 'id_desc'): ?>
                <input type="hidden" name="sirala" value="<?= e($sirala) ?>">
            <?php endif; ?>
            <?php if ($filterDurum !== ''): ?>
                <input type="hidden" name="durum" value="<?= e($filterDurum) ?>">
            <?php endif; ?>

            <div class="form-group" style="margin-bottom:0;">
                <label for="q">Arama</label>
                <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Müze adı, ülke, şehir, tür veya açıklama...">
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label for="filter_ulke">Ülke</label>
                <select id="filter_ulke" name="ulke_id">
                    <option value="">Tüm Ülkeler</option>
                    <?php foreach ($ulkeler as $ulke): ?>
                        <option value="<?= (int) $ulke['id'] ?>" <?= $filterUlke === (int) $ulke['id'] ? 'selected' : '' ?>>
                            <?= e($ulke['ad']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label for="filter_sehir">Şehir</label>
                <select id="filter_sehir" name="sehir_id">
                    <option value="">Tüm Şehirler</option>
                    <?php foreach ($sehirler as $sehir): ?>
                        <option value="<?= (int) $sehir['id'] ?>"
                                data-ulke-id="<?= (int) ($sehir['ulke_id'] ?? 0) ?>"
                                <?= $filterSehir === (int) $sehir['id'] ? 'selected' : '' ?>>
                            <?= e($sehir['ad']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label for="filter_tur">Müze Türü</label>
                <select id="filter_tur" name="tur_id">
                    <option value="">Tüm Türler</option>
                    <?php foreach ($turler as $tur): ?>
                        <option value="<?= (int) $tur['id'] ?>" <?= $filterTur === (int) $tur['id'] ? 'selected' : '' ?>>
                            <?= e($tur['ad']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="actions-wrap">
                <button type="submit" class="btn btn-primary">Ara</button>
                <?php if ($filtreAktif): ?>
                    <a href="index.php" class="btn btn-secondary">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Hızlı Keşif Şeridi -->
    <div class="quick-discovery-bar" aria-label="Hızlı keşif kısayolları">
        <div class="quick-chips-group">
            <span class="quick-bar-label">Hızlı Keşif:</span>

            <?php if ($turkiyeId > 0): ?>
                <?php $trAktif = ($filterUlke === $turkiyeId); ?>
                <a href="<?= e(build_query_url('index.php', ['ulke_id' => $trAktif ? null : $turkiyeId, 'sehir_id' => null, 'sayfa' => 1])) ?>"
                   class="quick-chip <?= $trAktif ? 'active' : '' ?>">
                    Türkiye Müzeleri
                </a>
            <?php endif; ?>

            <?php if ($arkeolojiId > 0): ?>
                <?php $arkAktif = ($filterTur === $arkeolojiId); ?>
                <a href="<?= e(build_query_url('index.php', ['tur_id' => $arkAktif ? null : $arkeolojiId, 'sayfa' => 1])) ?>"
                   class="quick-chip <?= $arkAktif ? 'active' : '' ?>">
                    Arkeoloji
                </a>
            <?php endif; ?>

            <?php $eskiAktif = ($sirala === 'kurulus_asc'); ?>
            <a href="<?= e(build_query_url('index.php', ['sirala' => $eskiAktif ? null : 'kurulus_asc', 'sayfa' => 1])) ?>"
               class="quick-chip <?= $eskiAktif ? 'active' : '' ?>">
                En Eski Kuruluşlar
            </a>

            <?php $acikAktif = ($filterDurum === 'acik'); ?>
            <a href="<?= e(build_query_url('index.php', ['durum' => $acikAktif ? null : 'acik', 'sayfa' => 1])) ?>"
               class="quick-chip chip-open <?= $acikAktif ? 'active' : '' ?>">
                Sadece Açık
            </a>

            <?php $bakimAktif = ($filterDurum === 'bakimda_kapali'); ?>
            <a href="<?= e(build_query_url('index.php', ['durum' => $bakimAktif ? null : 'bakimda_kapali', 'sayfa' => 1])) ?>"
               class="quick-chip <?= $bakimAktif ? 'active' : '' ?>">
                Bakımda / Kapalı
            </a>
        </div>

        <a href="index.php?islem=rastgele" class="btn btn-sm btn-discover">
            &#10022; Rastgele Müze Keşfet
        </a>
    </div>

    <!-- Harita ve Lejant -->
    <div id="map-container">
        <div class="map-wrapper">
            <div id="world-map"></div>
        </div>
        <div class="map-legend-bar">
            <div class="legend-items">
                <span class="legend-item">
                    <span class="legend-swatch swatch-open" aria-hidden="true"></span> Açık Müze
                </span>
                <span class="legend-item">
                    <span class="legend-swatch swatch-closed" aria-hidden="true"></span> Bakımda / Kapalı
                </span>
                <span class="legend-item">
                    <span class="legend-swatch swatch-cluster" aria-hidden="true"></span> Çoklu Müze Kümesi
                </span>
            </div>
            <span>Listedeki <strong>Haritada</strong> butonuyla ilgili müzeye doğrudan yakınlaşabilirsiniz.</span>
        </div>
    </div>
</section>

<section class="stats-grid" aria-label="Özet istatistikler">
    <a href="index.php" class="stat-card">
        <div class="stat-label">Toplam Müze</div>
        <div class="stat-value"><?= $navCounts['muzeler'] ?></div>
    </a>
    <a href="ulkeler.php" class="stat-card">
        <div class="stat-label">Ülkeler</div>
        <div class="stat-value"><?= $navCounts['ulkeler'] ?></div>
    </a>
    <a href="sehirler.php" class="stat-card">
        <div class="stat-label">Şehirler</div>
        <div class="stat-value"><?= $navCounts['sehirler'] ?></div>
    </a>
    <a href="turler.php" class="stat-card">
        <div class="stat-label">Müze Türleri</div>
        <div class="stat-value"><?= $navCounts['turler'] ?></div>
    </a>
</section>

<section class="card" aria-label="Müze listesi">
    <div class="card-header">
        <div>
            <h2>Müze Envanteri</h2>
            <span class="text-muted">Toplam <?= $totalFiltered ?> kayıt (Sayfa <?= $page ?> / <?= $totalPages ?>)</span>
        </div>

        <div class="list-toolbar">
            <!-- Sıralama Formu (Mevcut filtreleri korur) -->
            <form method="get" action="index.php" class="sort-form">
                <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
                <?php if ($filterUlke > 0): ?><input type="hidden" name="ulke_id" value="<?= $filterUlke ?>"><?php endif; ?>
                <?php if ($filterSehir > 0): ?><input type="hidden" name="sehir_id" value="<?= $filterSehir ?>"><?php endif; ?>
                <?php if ($filterTur > 0): ?><input type="hidden" name="tur_id" value="<?= $filterTur ?>"><?php endif; ?>
                <?php if ($filterDurum !== ''): ?><input type="hidden" name="durum" value="<?= e($filterDurum) ?>"><?php endif; ?>
                <label for="sirala">Sırala:</label>
                <select id="sirala" name="sirala" onchange="this.form.submit()">
                    <?php foreach ($siralaSecenekleri as $key => $opt): ?>
                        <option value="<?= e($key) ?>" <?= $sirala === $key ? 'selected' : '' ?>>
                            <?= e($opt['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <!-- Tablo / Katalog Fişi (Kart) Görünüm Anahtarı -->
            <div class="view-switcher" role="group" aria-label="Görünüm seçimi">
                <button type="button" class="view-btn active" data-view="table">Tablo</button>
                <button type="button" class="view-btn" data-view="cards">Katalog Fişi</button>
            </div>
        </div>
    </div>

    <?php if (empty($muzeler)): ?>
        <div class="empty-state">
            Arama kriterlerinize uygun müze bulunamadı.
        </div>
    <?php else: ?>
        <!-- 1. TABLO GÖRÜNÜMÜ -->
        <div id="view-table" class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Müze</th>
                        <th>Konum</th>
                        <th>Tür</th>
                        <th class="text-right">Kuruluş</th>
                        <th>Durum</th>
                        <th>İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($muzeler as $muze): ?>
                        <?php
                        $koordinatVar = ($muze['enlem'] !== null && $muze['boylam'] !== null && $muze['enlem'] !== '' && $muze['boylam'] !== '');
                        $konumLink = trim((string) ($muze['harita_url'] ?? ''));
                        if ($konumLink === '') {
                            $konumLink = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($muze['ad'] . ' ' . $muze['sehir_adi'] . ' ' . $muze['ulke_adi']);
                        }
                        ?>
                        <tr>
                            <td class="text-muted">#<?= (int) $muze['id'] ?></td>
                            <td>
                                <div class="book-title">
                                    <a href="muze_detay.php?id=<?= (int) $muze['id'] ?>" style="color: inherit; text-decoration: underline; text-underline-offset: 3px;">
                                        <?= e($muze['ad']) ?>
                                    </a>
                                </div>
                                <?php if ($muze['aciklama'] !== ''): ?>
                                    <div class="book-meta"><?= e($muze['aciklama']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="location-cell">
                                    <a href="<?= e(build_query_url('index.php', ['sehir_id' => $muze['sehir_id'], 'sayfa' => 1])) ?>"
                                       class="pill pill-neutral" style="text-decoration:none;">
                                        <?= e($muze['sehir_adi']) ?>
                                    </a>
                                    <a href="<?= e(build_query_url('index.php', ['ulke_id' => $muze['ulke_id'], 'sayfa' => 1])) ?>"
                                       class="location-country">
                                        <?= e($muze['ulke_adi']) ?>
                                    </a>
                                </div>
                            </td>
                            <td>
                                <a href="<?= e(build_query_url('index.php', ['tur_id' => $muze['tur_id'], 'sayfa' => 1])) ?>"
                                   class="pill" style="text-decoration:none;">
                                    <?= e($muze['tur_adi']) ?>
                                </a>
                            </td>
                            <td class="text-right"><?= e($muze['kurulus_yili'] ?? '—') ?></td>
                            <td>
                                <span class="pill <?= $muze['ziyaret_durumu'] === 'Açık' ? 'pill-open' : 'pill-neutral' ?>">
                                    <?= e($muze['ziyaret_durumu']) ?>
                                </span>
                            </td>
                            <td class="actions-cell">
                                <div class="actions-wrap">
                                    <?php if ($koordinatVar): ?>
                                        <button type="button" class="btn btn-sm btn-fly-map" data-fly-id="<?= (int) $muze['id'] ?>">
                                            Haritada
                                        </button>
                                    <?php else: ?>
                                        <a href="<?= e($konumLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                                            Harita &nearr;
                                        </a>
                                    <?php endif; ?>
                                    <a href="index.php?islem=duzenle&id=<?= (int) $muze['id'] ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                                    <form method="post" action="index.php" class="inline-form"
                                          onsubmit="return confirm('Bu müzeyi silmek istediğinize emin misiniz?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="sil">
                                        <input type="hidden" name="id" value="<?= (int) $muze['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- 2. KATALOG FİŞİ (KART GRID) GÖRÜNÜMÜ -->
        <div id="view-cards" class="catalog-grid is-hidden">
            <?php foreach ($muzeler as $muze): ?>
                <?php
                $koordinatVar = ($muze['enlem'] !== null && $muze['boylam'] !== null && $muze['enlem'] !== '' && $muze['boylam'] !== '');
                $konumLink = trim((string) ($muze['harita_url'] ?? ''));
                if ($konumLink === '') {
                    $konumLink = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($muze['ad'] . ' ' . $muze['sehir_adi'] . ' ' . $muze['ulke_adi']);
                }
                ?>
                <article class="catalog-card">
                    <div class="catalog-card-top">
                        <span class="catalog-card-id">Kayıt No. #<?= str_pad((string) (int) $muze['id'], 3, '0', STR_PAD_LEFT) ?></span>
                        <span class="pill <?= $muze['ziyaret_durumu'] === 'Açık' ? 'pill-open' : 'pill-neutral' ?>">
                            <?= e($muze['ziyaret_durumu']) ?>
                        </span>
                    </div>

                    <div class="catalog-card-body">
                        <h3 class="catalog-card-title">
                            <a href="muze_detay.php?id=<?= (int) $muze['id'] ?>"><?= e($muze['ad']) ?></a>
                        </h3>

                        <div class="catalog-card-tags">
                            <a href="<?= e(build_query_url('index.php', ['tur_id' => $muze['tur_id'], 'sayfa' => 1])) ?>"
                               class="pill" style="text-decoration:none;">
                                <?= e($muze['tur_adi']) ?>
                            </a>
                            <a href="<?= e(build_query_url('index.php', ['sehir_id' => $muze['sehir_id'], 'sayfa' => 1])) ?>"
                               class="pill pill-neutral" style="text-decoration:none;">
                                <?= e($muze['sehir_adi']) ?>
                            </a>
                        </div>

                        <?php if ($muze['aciklama'] !== ''): ?>
                            <p class="catalog-card-desc"><?= e($muze['aciklama']) ?></p>
                        <?php endif; ?>

                        <div class="catalog-card-meta">
                            <a href="<?= e(build_query_url('index.php', ['ulke_id' => $muze['ulke_id'], 'sayfa' => 1])) ?>"
                               class="location-country">
                                <?= e($muze['ulke_adi']) ?>
                            </a>
                            <span>Kuruluş: <strong><?= e($muze['kurulus_yili'] ?? '—') ?></strong></span>
                        </div>
                    </div>

                    <div class="catalog-card-footer">
                        <div class="actions-wrap">
                            <a href="muze_detay.php?id=<?= (int) $muze['id'] ?>" class="btn btn-primary btn-sm">Detay</a>
                            <?php if ($koordinatVar): ?>
                                <button type="button" class="btn btn-sm btn-fly-map" data-fly-id="<?= (int) $muze['id'] ?>">
                                    Haritada
                                </button>
                            <?php else: ?>
                                <a href="<?= e($konumLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                                    Harita &nearr;
                                </a>
                            <?php endif; ?>
                        </div>

                        <div class="actions-wrap">
                            <a href="index.php?islem=duzenle&id=<?= (int) $muze['id'] ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                            <form method="post" action="index.php" class="inline-form"
                                  onsubmit="return confirm('Bu müzeyi silmek istediğinize emin misiniz?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="sil">
                                <input type="hidden" name="id" value="<?= (int) $muze['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <span class="text-muted">
                    Gösterilen: <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalFiltered) ?> / <?= $totalFiltered ?>
                </span>
                <div class="pagination-links">
                    <a class="page-link <?= $page <= 1 ? 'disabled' : '' ?>"
                       href="<?= e(build_query_url('index.php', ['sayfa' => max(1, $page - 1)])) ?>">Önceki</a>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a class="page-link <?= $p === $page ? 'active' : '' ?>"
                           href="<?= e(build_query_url('index.php', ['sayfa' => $p])) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <a class="page-link <?= $page >= $totalPages ? 'disabled' : '' ?>"
                       href="<?= e(build_query_url('index.php', ['sayfa' => min($totalPages, $page + 1)])) ?>">Sonraki</a>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script>
const filtreKombinasyonlari = <?= json_encode($filtreKombinasyonlari, JSON_UNESCAPED_UNICODE) ?>;
const haritaMuzeleri = <?= json_encode($haritaMuzeleri, JSON_UNESCAPED_UNICODE) ?>;
const filtreAktifMi = <?= $filtreAktif ? 'true' : 'false' ?>;

function htmlEscape(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function initViewSwitcher() {
    const tableView = document.getElementById('view-table');
    const cardsView = document.getElementById('view-cards');
    const buttons = document.querySelectorAll('.view-btn');
    if (!tableView || !cardsView || buttons.length === 0) return;

    function applyView(viewName) {
        const isCards = viewName === 'cards';
        tableView.classList.toggle('is-hidden', isCards);
        cardsView.classList.toggle('is-hidden', !isCards);

        buttons.forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === (isCards ? 'cards' : 'table'));
        });

        try {
            localStorage.setItem('muze_katalog_gorunum', isCards ? 'cards' : 'table');
        } catch (e) {}
    }

    buttons.forEach(btn => {
        btn.addEventListener('click', () => applyView(btn.dataset.view));
    });

    let savedView = 'table';
    try {
        savedView = localStorage.getItem('muze_katalog_gorunum') || 'table';
    } catch (e) {}
    applyView(savedView);
}

function initWorldMap() {
    const mapEl = document.getElementById('world-map');
    if (!mapEl || typeof L === 'undefined') return;

    const map = L.map('world-map', {
        center: [32, 22],
        zoom: 2,
        minZoom: 2,
        worldCopyJump: true
    });

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19
    }).addTo(map);

    const markers = L.markerClusterGroup({
        maxClusterRadius: 42,
        iconCreateFunction: function (cluster) {
            const count = cluster.getChildCount();
            const size = count >= 20 ? 38 : (count >= 5 ? 32 : 26);
            return L.divIcon({
                html: '<span>' + count + '</span>',
                className: 'vintage-cluster',
                iconSize: [size, size]
            });
        }
    });

    const markerById = {};
    const bounds = [];

    haritaMuzeleri.forEach(m => {
        const lat = parseFloat(m.enlem);
        const lng = parseFloat(m.boylam);
        if (Number.isNaN(lat) || Number.isNaN(lng)) return;

        const pinClass = m.ziyaret_durumu === 'Açık' ? 'vintage-pin' : 'vintage-pin pin-bakimda';
        const icon = L.divIcon({
            className: pinClass,
            iconSize: [14, 14],
            iconAnchor: [7, 7],
            popupAnchor: [0, -8]
        });

        const durumClass = m.ziyaret_durumu === 'Açık' ? 'pill pill-open' : 'pill pill-neutral';
        const yilBilgisi = m.kurulus_yili ? ' &middot; ' + htmlEscape(m.kurulus_yili) : '';
        const popupHtml = `
            <div class="map-popup-title">${htmlEscape(m.ad)}</div>
            <div class="map-popup-meta">${htmlEscape(m.sehir_adi)}, ${htmlEscape(m.ulke_adi)}${yilBilgisi}</div>
            <div class="map-popup-footer">
                <span class="${durumClass}">${htmlEscape(m.ziyaret_durumu)}</span>
                <a href="muze_detay.php?id=${parseInt(m.id, 10)}" class="btn btn-primary btn-sm">Detaya Git &rarr;</a>
            </div>
        `;

        const marker = L.marker([lat, lng], { icon }).bindPopup(popupHtml);
        markers.addLayer(marker);
        markerById[String(m.id)] = marker;
        bounds.push([lat, lng]);
    });

    map.addLayer(markers);

    if (filtreAktifMi && bounds.length > 0) {
        if (bounds.length === 1) {
            map.setView(bounds[0], 13);
        } else {
            map.fitBounds(bounds, { padding: [40, 40], maxZoom: 12 });
        }
    }

    const mapContainer = document.getElementById('map-container');
    const toggleBtn = document.getElementById('toggle-map-btn');
    const resetBtn = document.getElementById('reset-map-btn');
    const atlasSection = document.getElementById('atlas-section');

    function haritayiAc() {
        if (mapContainer && mapContainer.style.display === 'none') {
            mapContainer.style.display = 'block';
            if (toggleBtn) toggleBtn.textContent = 'Haritayı Gizle';
            map.invalidateSize();
        }
    }

    if (toggleBtn && mapContainer) {
        toggleBtn.addEventListener('click', () => {
            const gizli = mapContainer.style.display === 'none';
            mapContainer.style.display = gizli ? 'block' : 'none';
            toggleBtn.textContent = gizli ? 'Haritayı Gizle' : 'Haritayı Göster';
            if (gizli) {
                setTimeout(() => map.invalidateSize(), 50);
            }
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            haritayiAc();
            map.closePopup();
            if (filtreAktifMi && bounds.length > 1) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: 12 });
            } else {
                map.flyTo([32, 22], 2, { duration: 0.8 });
            }
        });
    }

    // Tablo ve Katalog Fişi kartlarından haritaya odaklan (flyTo)
    document.querySelectorAll('.btn-fly-map').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.flyId;
            const marker = markerById[String(id)];
            if (!marker) return;

            haritayiAc();
            if (atlasSection) {
                atlasSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            setTimeout(() => {
                map.invalidateSize();
                markers.zoomToShowLayer(marker, () => {
                    const latLng = marker.getLatLng();
                    map.flyTo(latLng, Math.max(map.getZoom(), 14), { duration: 0.9 });
                    marker.openPopup();
                });
            }, 250);
        });
    });
}

function bagliSehirFiltrele(ulkeSelectId, sehirSelectId, onDegisim) {
    const ulkeSelect = document.getElementById(ulkeSelectId);
    const sehirSelect = document.getElementById(sehirSelectId);
    if (!ulkeSelect || !sehirSelect) return;

    const varsayilanSecenek = sehirSelect.options[0].cloneNode(true);
    const tumSehirler = Array.from(sehirSelect.options).slice(1).map(opt => ({
        value: opt.value,
        text: opt.textContent,
        ulkeId: opt.dataset.ulkeId || ''
    }));

    function guncelle() {
        const seciliUlke = ulkeSelect.value;
        const oncekiSehir = sehirSelect.value;

        sehirSelect.innerHTML = '';
        sehirSelect.appendChild(varsayilanSecenek.cloneNode(true));

        let oncekiHalaGecerli = false;
        tumSehirler.forEach(sehir => {
            if (seciliUlke === '' || sehir.ulkeId === seciliUlke) {
                const opt = document.createElement('option');
                opt.value = sehir.value;
                opt.textContent = sehir.text;
                opt.dataset.ulkeId = sehir.ulkeId;
                if (sehir.value === oncekiSehir) {
                    opt.selected = true;
                    oncekiHalaGecerli = true;
                }
                sehirSelect.appendChild(opt);
            }
        });

        if (!oncekiHalaGecerli) {
            sehirSelect.value = '';
        }

        if (typeof onDegisim === 'function') {
            onDegisim();
        }
    }

    ulkeSelect.addEventListener('change', guncelle);
    guncelle();
}

function bagliTurFiltrele(ulkeSelectId, sehirSelectId, turSelectId) {
    const ulkeSelect = document.getElementById(ulkeSelectId);
    const sehirSelect = document.getElementById(sehirSelectId);
    const turSelect = document.getElementById(turSelectId);
    if (!ulkeSelect || !sehirSelect || !turSelect) return () => {};

    const varsayilanSecenek = turSelect.options[0].cloneNode(true);
    const tumTurler = Array.from(turSelect.options).slice(1).map(opt => ({
        value: opt.value,
        text: opt.textContent
    }));

    function guncelle() {
        const seciliUlke = ulkeSelect.value;
        const seciliSehir = sehirSelect.value;
        const oncekiTur = turSelect.value;
        const filtreAktif = seciliUlke !== '' || seciliSehir !== '';

        const uygunTurIdleri = new Set(
            filtreKombinasyonlari
                .filter(k =>
                    (seciliUlke === '' || String(k.ulke_id) === seciliUlke) &&
                    (seciliSehir === '' || String(k.sehir_id) === seciliSehir)
                )
                .map(k => String(k.tur_id))
        );

        turSelect.innerHTML = '';
        turSelect.appendChild(varsayilanSecenek.cloneNode(true));

        let oncekiHalaGecerli = false;
        tumTurler.forEach(tur => {
            if (!filtreAktif || uygunTurIdleri.has(tur.value)) {
                const opt = document.createElement('option');
                opt.value = tur.value;
                opt.textContent = tur.text;
                if (tur.value === oncekiTur) {
                    opt.selected = true;
                    oncekiHalaGecerli = true;
                }
                turSelect.appendChild(opt);
            }
        });

        if (!oncekiHalaGecerli) {
            turSelect.value = '';
        }
    }

    sehirSelect.addEventListener('change', guncelle);
    return guncelle;
}

document.addEventListener('DOMContentLoaded', () => {
    initViewSwitcher();
    initWorldMap();
    const turGuncelle = bagliTurFiltrele('filter_ulke', 'filter_sehir', 'filter_tur');
    bagliSehirFiltrele('filter_ulke', 'filter_sehir', turGuncelle);
    bagliSehirFiltrele('ulke_id', 'sehir_id');
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>