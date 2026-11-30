<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
        redirect('ulkeler.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'ekle' || $action === 'guncelle') {
        $id       = (int) ($_POST['id'] ?? 0);
        $ad       = trim((string) ($_POST['ad'] ?? ''));
        $kita     = trim((string) ($_POST['kita'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));

        if ($ad === '') {
            set_flash('error', 'Ülke adı zorunludur.');
            redirect($action === 'guncelle' ? 'ulkeler.php?duzenle=' . $id : 'ulkeler.php');
        }

        try {
            if ($action === 'ekle') {
                $stmt = $pdo->prepare('INSERT INTO ulkeler (ad, kita, aciklama) VALUES (:ad, :kita, :aciklama)');
                $stmt->execute([':ad' => $ad, ':kita' => $kita, ':aciklama' => $aciklama]);
                set_flash('success', '"' . $ad . '" ülkesi eklendi.');
            } else {
                $stmt = $pdo->prepare('UPDATE ulkeler SET ad = :ad, kita = :kita, aciklama = :aciklama WHERE id = :id');
                $stmt->execute([':id' => $id, ':ad' => $ad, ':kita' => $kita, ':aciklama' => $aciklama]);
                set_flash('success', '"' . $ad . '" ülkesi güncellendi.');
            }
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                set_flash('error', '"' . $ad . '" adlı ülke zaten kayıtlı.');
            } else {
                set_flash('error', 'Veritabanı hatası: ' . $e->getMessage());
            }
            redirect($action === 'guncelle' ? 'ulkeler.php?duzenle=' . $id : 'ulkeler.php');
        }

        redirect('ulkeler.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT ad FROM ulkeler WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $ulke = $stmt->fetch();

        if (!$ulke) {
            set_flash('error', 'Silinecek ülke bulunamadı.');
            redirect('ulkeler.php');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM muzeler WHERE ulke_id = :id');
        $cntStmt->execute([':id' => $id]);
        $linked = (int) $cntStmt->fetchColumn();

        if ($linked > 0) {
            set_flash('error', '"' . $ulke['ad'] . '" ülkesine bağlı ' . $linked . ' müze bulunduğu için silinemez. Önce bu müzeleri güncelleyin veya silin.');
            redirect('ulkeler.php');
        }

        $del = $pdo->prepare('DELETE FROM ulkeler WHERE id = :id');
        $del->execute([':id' => $id]);
        set_flash('success', '"' . $ulke['ad'] . '" ülkesi silindi.');
        redirect('ulkeler.php');
    }
}

$editCountry = null;
if (isset($_GET['duzenle'])) {
    $stmt = $pdo->prepare('SELECT * FROM ulkeler WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['duzenle']]);
    $editCountry = $stmt->fetch() ?: null;
}

$q = trim((string) ($_GET['q'] ?? ''));
$whereSql = '';
$params = [];
if ($q !== '') {
    $whereSql = 'WHERE tr_lower(u.ad) LIKE :q OR tr_lower(u.kita) LIKE :q OR tr_lower(u.aciklama) LIKE :q';
    $params[':q'] = '%' . tr_lower($q) . '%';
}

$stmt = $pdo->prepare("
    SELECT u.*, COUNT(m.id) AS muze_sayisi
    FROM ulkeler u
    LEFT JOIN muzeler m ON m.ulke_id = u.id
    {$whereSql}
    GROUP BY u.id
    ORDER BY u.ad ASC
");
$stmt->execute($params);
$ulkeler = $stmt->fetchAll();

$navCounts = get_nav_counts($pdo);
$pageTitle = 'Ülkeler';
$activeNav = 'ulkeler';

require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Ülkeler</h1>
        <p class="page-subtitle">Ülke kayıtlarını yönetin; her ülkeye bağlı müze sayısını görüntüleyin.</p>
    </div>
</div>

<div class="split-layout">
    <section class="card" aria-label="Ülke formu">
        <div class="card-header">
            <h2><?= $editCountry ? 'Ülke Düzenle' : 'Yeni Ülke Ekle' ?></h2>
            <?php if ($editCountry): ?>
                <a href="ulkeler.php" class="btn btn-secondary btn-sm">İptal</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="ulkeler.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCountry ? 'guncelle' : 'ekle' ?>">
                <?php if ($editCountry): ?>
                    <input type="hidden" name="id" value="<?= (int) $editCountry['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="ad">Ülke Adı *</label>
                    <input type="text" id="ad" name="ad" required maxlength="120"
                           value="<?= e($editCountry['ad'] ?? '') ?>" placeholder="Örn: Türkiye">
                </div>

                <div class="form-group">
                    <label for="kita">Kıta</label>
                    <input type="text" id="kita" name="kita" maxlength="80"
                           value="<?= e($editCountry['kita'] ?? '') ?>" placeholder="Örn: Avrupa">
                </div>

                <div class="form-group">
                    <label for="aciklama">Kısa Açıklama</label>
                    <textarea id="aciklama" name="aciklama" placeholder="Ülkenin müzecilik mirası hakkında kısa not..."><?= e($editCountry['aciklama'] ?? '') ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $editCountry ? 'Güncelle' : 'Ülke Ekle' ?>
                    </button>
                    <?php if ($editCountry): ?>
                        <a href="ulkeler.php" class="btn btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <section class="card" aria-label="Ülke listesi">
        <div class="card-header">
            <h2>Ülke Listesi (<?= count($ulkeler) ?>)</h2>
        </div>
        <div class="card-body" style="border-bottom:1px solid var(--border);">
            <form method="get" action="ulkeler.php" class="search-bar">
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ülke adı, kıta veya açıklamada ara...">
                <button type="submit" class="btn btn-primary">Ara</button>
                <?php if ($q !== ''): ?>
                    <a href="ulkeler.php" class="btn btn-secondary">Temizle</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($ulkeler)): ?>
            <div class="empty-state">Kayıtlı ülke bulunamadı.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Ülke</th>
                            <th>Kıta</th>
                            <th class="text-right">Müzeler</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ulkeler as $u): ?>
                            <tr>
                                <td>
                                    <div class="book-title"><?= e($u['ad']) ?></div>
                                    <?php if ($u['aciklama'] !== ''): ?>
                                        <div class="book-meta"><?= e($u['aciklama']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($u['kita'] ?: '—') ?></td>
                                <td class="text-right">
                                    <a href="index.php?ulke_id=<?= (int) $u['id'] ?>" class="pill" style="text-decoration:none;">
                                        <?= (int) $u['muze_sayisi'] ?> müze
                                    </a>
                                </td>
                                <td class="actions-cell">
                                    <div class="actions-wrap">
                                        <a href="ulkeler.php?duzenle=<?= (int) $u['id'] ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                                        <form method="post" action="ulkeler.php" class="inline-form"
                                              onsubmit="return confirm('Bu ülkeyi silmek istediğinize emin misiniz?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="sil">
                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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