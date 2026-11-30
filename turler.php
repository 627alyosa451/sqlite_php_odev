<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
        redirect('turler.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'ekle' || $action === 'guncelle') {
        $id       = (int) ($_POST['id'] ?? 0);
        $ad       = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));

        if ($ad === '') {
            set_flash('error', 'Tür adı zorunludur.');
            redirect($action === 'guncelle' ? 'turler.php?duzenle=' . $id : 'turler.php');
        }

        try {
            if ($action === 'ekle') {
                $stmt = $pdo->prepare('INSERT INTO turler (ad, aciklama) VALUES (:ad, :aciklama)');
                $stmt->execute([':ad' => $ad, ':aciklama' => $aciklama]);
                set_flash('success', '"' . $ad . '" türü eklendi.');
            } else {
                $stmt = $pdo->prepare('UPDATE turler SET ad = :ad, aciklama = :aciklama WHERE id = :id');
                $stmt->execute([':id' => $id, ':ad' => $ad, ':aciklama' => $aciklama]);
                set_flash('success', '"' . $ad . '" türü güncellendi.');
            }
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                set_flash('error', '"' . $ad . '" adlı tür zaten kayıtlı.');
            } else {
                set_flash('error', 'Veritabanı hatası: ' . $e->getMessage());
            }
            redirect($action === 'guncelle' ? 'turler.php?duzenle=' . $id : 'turler.php');
        }

        redirect('turler.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT ad FROM turler WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $tur = $stmt->fetch();

        if (!$tur) {
            set_flash('error', 'Silinecek tür bulunamadı.');
            redirect('turler.php');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM muzeler WHERE tur_id = :id');
        $cntStmt->execute([':id' => $id]);
        $linked = (int) $cntStmt->fetchColumn();

        if ($linked > 0) {
            set_flash('error', '"' . $tur['ad'] . '" türüne bağlı ' . $linked . ' müze bulunduğu için silinemez. Önce bu müzelerin türünü değiştirin veya silin.');
            redirect('turler.php');
        }

        $del = $pdo->prepare('DELETE FROM turler WHERE id = :id');
        $del->execute([':id' => $id]);
        set_flash('success', '"' . $tur['ad'] . '" türü silindi.');
        redirect('turler.php');
    }
}

$editType = null;
if (isset($_GET['duzenle'])) {
    $stmt = $pdo->prepare('SELECT * FROM turler WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['duzenle']]);
    $editType = $stmt->fetch() ?: null;
}

$q = trim((string) ($_GET['q'] ?? ''));
$whereSql = '';
$params = [];
if ($q !== '') {
    $whereSql = 'WHERE tr_lower(t.ad) LIKE :q OR tr_lower(t.aciklama) LIKE :q';
    $params[':q'] = '%' . tr_lower($q) . '%';
}

$stmt = $pdo->prepare("
    SELECT t.*, COUNT(m.id) AS muze_sayisi
    FROM turler t
    LEFT JOIN muzeler m ON m.tur_id = t.id
    {$whereSql}
    GROUP BY t.id
    ORDER BY t.ad ASC
");
$stmt->execute($params);
$turler = $stmt->fetchAll();

$navCounts = get_nav_counts($pdo);
$pageTitle = 'Müze Türleri';
$activeNav = 'turler';

require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Müze Türleri</h1>
        <p class="page-subtitle">Müze türlerini yönetin, arayın ve ilgili türdeki müzeleri görüntüleyin.</p>
    </div>
</div>

<div class="split-layout">
    <section class="card" aria-label="Tür formu">
        <div class="card-header">
            <h2><?= $editType ? 'Tür Düzenle' : 'Yeni Tür Ekle' ?></h2>
            <?php if ($editType): ?>
                <a href="turler.php" class="btn btn-secondary btn-sm">İptal</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="turler.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editType ? 'guncelle' : 'ekle' ?>">
                <?php if ($editType): ?>
                    <input type="hidden" name="id" value="<?= (int) $editType['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="ad">Tür Adı *</label>
                    <input type="text" id="ad" name="ad" required maxlength="120"
                           value="<?= e($editType['ad'] ?? '') ?>" placeholder="Örn: Arkeoloji">
                </div>

                <div class="form-group">
                    <label for="aciklama">Açıklama</label>
                    <textarea id="aciklama" name="aciklama" placeholder="Müze türü hakkında kısa açıklama..."><?= e($editType['aciklama'] ?? '') ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $editType ? 'Güncelle' : 'Tür Ekle' ?>
                    </button>
                    <?php if ($editType): ?>
                        <a href="turler.php" class="btn btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <section class="card" aria-label="Tür listesi">
        <div class="card-header">
            <h2>Tür Listesi (<?= count($turler) ?>)</h2>
        </div>
        <div class="card-body" style="border-bottom:1px solid var(--border);">
            <form method="get" action="turler.php" class="search-bar">
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Tür adı veya açıklamada ara...">
                <button type="submit" class="btn btn-primary">Ara</button>
                <?php if ($q !== ''): ?>
                    <a href="turler.php" class="btn btn-secondary">Temizle</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($turler)): ?>
            <div class="empty-state">Kayıtlı tür bulunamadı.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Tür</th>
                            <th class="text-right">Müzeler</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($turler as $t): ?>
                            <tr>
                                <td>
                                    <div class="book-title"><?= e($t['ad']) ?></div>
                                    <?php if ($t['aciklama'] !== ''): ?>
                                        <div class="book-meta"><?= e($t['aciklama']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <a href="index.php?tur_id=<?= (int) $t['id'] ?>" class="pill" style="text-decoration:none;">
                                        <?= (int) $t['muze_sayisi'] ?> müze
                                    </a>
                                </td>
                                <td class="actions-cell">
                                    <div class="actions-wrap">
                                        <a href="turler.php?duzenle=<?= (int) $t['id'] ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                                        <form method="post" action="turler.php" class="inline-form"
                                              onsubmit="return confirm('Bu türü silmek istediğinize emin misiniz?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="sil">
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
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