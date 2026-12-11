<?php
require_once 'db.php';

function getAllContent($pdo) {
    $stmt = $pdo->query("SELECT * FROM dashboard_content ORDER BY id DESC");
    return $stmt->fetchAll();
}

function getContentById($pdo, $id) {
    $stmt = $pdo->prepare("SELECT * FROM dashboard_content WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function createContent($pdo, $section, $content, $meta) {
    $stmt = $pdo->prepare("INSERT INTO dashboard_content (section, content, meta) VALUES (?,?,?)");
    return $stmt->execute([$section, $content, $meta]);
}

function updateContent($pdo, $id, $section, $content, $meta) {
    $stmt = $pdo->prepare("UPDATE dashboard_content SET section=?, content=?, meta=? WHERE id=?");
    return $stmt->execute([$section, $content, $meta, $id]);
}

function deleteContent($pdo, $id) {
    $stmt = $pdo->prepare("DELETE FROM dashboard_content WHERE id=?");
    return $stmt->execute([$id]);
}
?>