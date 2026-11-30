<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
        redirect('sehirler.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'ekle' || $action === 'guncelle') {
        $id      = (int) ($_POST['id'] ?? 0);
        $ad      = trim((string) ($_POST['ad'] ?? ''));
        $ulkeAdi = trim((string) ($_POST['ulke_adi'] ?? ''));

        if ($ad === '') {
            set_flash('error', 'Şehir adı zorunludur.');
            redirect($action === 'guncelle' ? 'sehirler.php?duzenle=' . $id : 'sehirler.php');
        }

        try {
            if ($action === 'ekle') {
                $stmt = $pdo->prepare('INSERT INTO sehirler (ad, ulke_adi) VALUES (:ad, :ulke_adi)');
                $stmt->execute([':ad' => $ad, ':ulke_adi' => $ulkeAdi]);
                set_flash('success', '"' . $ad . '" şehri eklendi.');
            } else {
                $stmt = $pdo->prepare('UPDATE sehirler SET ad = :ad, ulke_adi = :ulke_adi WHERE id = :id');
                $stmt->execute([':id' => $id, ':ad' => $ad, ':ulke_adi' => $ulkeAdi]);
                set_flash('success', '"' . $ad . '" şehri güncellendi.');
            }
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                set_flash('error', '"' . $ad . '" adlı şehir zaten kayıtlı.');
            } else {
                set_flash('error', 'Veritabanı hatası: ' . $e->getMessage());
            }
            redirect($action === 'guncelle' ? 'sehirler.php?duzenle=' . $id : 'sehirler.php');
        }

        redirect('sehirler.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT ad FROM sehirler WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $sehir = $stmt->fetch();

        if (!$sehir) {
            set_flash('error', 'Silinecek şehir bulunamadı.');
            redirect('sehirler.php');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM muzeler WHERE sehir_id = :id');
        $cntStmt->execute([':id' => $id]);
        $linked = (int) $cntStmt->fetchColumn();

        if ($linked > 0) {
            set_flash('error', '"' . $sehir['ad'] . '" şehrine bağlı ' . $linked . ' müze bulunduğu için silinemez. Önce bu müzeleri güncelleyin veya silin.');
            redirect('sehirler.php');
        }

        $del = $pdo->prepare('DELETE FROM sehirler WHERE id = :id');
        $del->execute([':id' => $id]);
        set_flash('success', '"' . $sehir['ad'] . '" şehri silindi.');
        redirect('sehirler.php');
    }
}

$editCity = null;
if (isset($_GET['duzenle'])) {
    $stmt = $pdo->prepare('SELECT * FROM sehirler WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['duzenle']]);
    $editCity = $stmt->fetch() ?: null;
}

$q = trim((string) ($_GET['q'] ?? ''));
$whereSql = '';
$params = [];
if ($q !== '') {
    $whereSql = 'WHERE tr_lower(s.ad) LIKE :q OR tr_lower(s.ulke_adi) LIKE :q';
    $params[':q'] = '%' . tr_lower($q) . '%';
}

$stmt = $pdo->prepare("
    SELECT s.*, COUNT(m.id) AS muze_sayisi
    FROM sehirler s
    LEFT JOIN muzeler m ON m.sehir_id = s.id
    {$whereSql}
    GROUP BY s.id
    ORDER BY s.ad ASC
");
$stmt->execute($params);
$sehirler = $stmt->fetchAll();

$navCounts = get_nav_counts($pdo);
$pageTitle = 'Şehirler';
$activeNav = 'sehirler';

require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Şehirler</h1>
        <p class="page-subtitle">Şehir kayıtlarını ekleyin, arayın, güncelleyin veya bağlı müzeleri listeleyin.</p>
    </div>
</div>

<div class="split-layout">
    <section class="card" aria-label="Şehir formu">
        <div class="card-header">
            <h2><?= $editCity ? 'Şehir Düzenle' : 'Yeni Şehir Ekle' ?></h2>
            <?php if ($editCity): ?>
                <a href="sehirler.php" class="btn btn-secondary btn-sm">İptal</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="sehirler.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCity ? 'guncelle' : 'ekle' ?>">
                <?php if ($editCity): ?>
                    <input type="hidden" name="id" value="<?= (int) $editCity['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="ad">Şehir Adı *</label>
                    <input type="text" id="ad" name="ad" required maxlength="120"
                           value="<?= e($editCity['ad'] ?? '') ?>" placeholder="Örn: Ankara">
                </div>

                <div class="form-group">
                    <label for="ulke_adi">Ülke</label>
                    <input type="text" id="ulke_adi" name="ulke_adi" maxlength="120"
                           value="<?= e($editCity['ulke_adi'] ?? '') ?>" placeholder="Örn: Türkiye">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $editCity ? 'Güncelle' : 'Şehir Ekle' ?>
                    </button>
                    <?php if ($editCity): ?>
                        <a href="sehirler.php" class="btn btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <section class="card" aria-label="Şehir listesi">
        <div class="card-header">
            <h2>Şehir Listesi (<?= count($sehirler) ?>)</h2>
        </div>
        <div class="card-body" style="border-bottom:1px solid var(--border);">
            <form method="get" action="sehirler.php" class="search-bar">
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Şehir veya ülke adında ara...">
                <button type="submit" class="btn btn-primary">Ara</button>
                <?php if ($q !== ''): ?>
                    <a href="sehirler.php" class="btn btn-secondary">Temizle</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($sehirler)): ?>
            <div class="empty-state">Kayıtlı şehir bulunamadı.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Şehir</th>
                            <th>Ülke</th>
                            <th class="text-right">Müzeler</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sehirler as $s): ?>
                            <tr>
                                <td><div class="book-title"><?= e($s['ad']) ?></div></td>
                                <td><?= e($s['ulke_adi'] ?: '—') ?></td>
                                <td class="text-right">
                                    <a href="index.php?sehir_id=<?= (int) $s['id'] ?>" class="pill" style="text-decoration:none;">
                                        <?= (int) $s['muze_sayisi'] ?> müze
                                    </a>
                                </td>
                                <td class="actions-cell">
                                    <div class="actions-wrap">
                                        <a href="sehirler.php?duzenle=<?= (int) $s['id'] ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                                        <form method="post" action="sehirler.php" class="inline-form"
                                              onsubmit="return confirm('Bu şehri silmek istediğinize emin misiniz?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="sil">
                                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>