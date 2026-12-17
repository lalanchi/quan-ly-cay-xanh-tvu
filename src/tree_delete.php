<?php
require __DIR__ . '/config.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Phương thức không được hỗ trợ.');
}
verify_csrf();
$pdo = db();
$treeId = trim((string) ($_POST['ma_cay'] ?? ''));
if ($treeId === '') {
    http_response_code(400);
    exit('Thiếu mã cây cần xóa.');
}
$pdo->beginTransaction();
try {
    $existingTree = $pdo->prepare('SELECT 1 FROM cay_xanh WHERE ma_cay = ? FOR UPDATE');
    $existingTree->execute([$treeId]);
    if (!$existingTree->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(404);
        exit('Không tìm thấy cây cần xóa.');
    }
    $history = $pdo->prepare('DELETE FROM lich_su_cham_soc WHERE ma_cay = ?');
    $history->execute([$treeId]);
    $tree = $pdo->prepare('DELETE FROM cay_xanh WHERE ma_cay = ?');
    $tree->execute([$treeId]);
    log_activity('xóa', 'tree', $treeId, 'Xóa hồ sơ cây và lịch sử chăm sóc');
    $pdo->commit();
} catch (Throwable $exception) {
    $pdo->rollBack();
    throw $exception;
}
redirect('trees.php');