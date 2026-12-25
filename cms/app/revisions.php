<?php
/**
 * MyBlog CMS — revisi & simpan otomatis tulisan.
 *
 * - "revision": salinan judul/isi/ringkasan setiap kali tulisan disimpan
 *   (maksimal MB_MAX_REVISIONS per tulisan, yang tertua dibuang).
 * - "autosave": satu salinan per pengguna per tulisan yang diperbarui
 *   otomatis oleh editor setiap ~30 detik, tanpa mengubah tulisan aslinya.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_MAX_REVISIONS = 30;
const MB_UNTITLED = '(Tanpa judul)';
const MB_REVISION_FIELDS = ['title', 'content', 'excerpt'];

function revision_fields(array $src): array
{
    $out = [];
    foreach (MB_REVISION_FIELDS as $f) {
        $out[$f] = (string) ($src[$f] ?? '');
    }
    return $out;
}

function revision_same(array $a, array $b): bool
{
    return revision_fields($a) === revision_fields($b);
}

/** Simpan revisi bila berbeda dari revisi terakhir. Mengembalikan id atau 0. */
function save_revision(int $postId, int $userId, array $data): int
{
    $last = q_one("SELECT title, content, excerpt FROM {revisions} WHERE post_id = ? AND kind = 'revision' ORDER BY id DESC LIMIT 1", [$postId]);
    if ($last && revision_same($last, $data)) {
        return 0;
    }
    $id = db_insert('revisions', revision_fields($data) + [
        'post_id' => $postId, 'user_id' => $userId ?: null, 'kind' => 'revision', 'created_at' => now(),
    ]);
    // Buang revisi tertua di atas batas.
    $keep = q_val("SELECT id FROM {revisions} WHERE post_id = ? AND kind = 'revision' ORDER BY id DESC LIMIT 1 OFFSET ?", [$postId, MB_MAX_REVISIONS - 1]);
    if ($keep) {
        q("DELETE FROM {revisions} WHERE post_id = ? AND kind = 'revision' AND id < ?", [$postId, (int) $keep]);
    }
    return $id;
}

/** Pastikan keadaan tulisan sebelum diubah tercatat (tulisan lama tanpa riwayat). */
function ensure_base_revision(array $post): void
{
    $has = q_val("SELECT id FROM {revisions} WHERE post_id = ? AND kind = 'revision' LIMIT 1", [(int) $post['id']]);
    if (!$has) {
        db_insert('revisions', revision_fields($post) + [
            'post_id' => (int) $post['id'], 'user_id' => (int) $post['author_id'] ?: null, 'kind' => 'revision',
            'created_at' => (string) ($post['updated_at'] ?? now()),
        ]);
    }
}

function save_autosave(int $postId, int $userId, array $data): void
{
    $id = q_val("SELECT id FROM {revisions} WHERE post_id = ? AND user_id = ? AND kind = 'autosave' LIMIT 1", [$postId, $userId]);
    if ($id) {
        db_update('revisions', revision_fields($data) + ['created_at' => now()], (int) $id);
    } else {
        db_insert('revisions', revision_fields($data) + ['post_id' => $postId, 'user_id' => $userId, 'kind' => 'autosave', 'created_at' => now()]);
    }
}

function get_autosave(int $postId, int $userId): ?array
{
    return q_one("SELECT * FROM {revisions} WHERE post_id = ? AND user_id = ? AND kind = 'autosave' LIMIT 1", [$postId, $userId]);
}

function delete_autosave(int $postId, int $userId): void
{
    q("DELETE FROM {revisions} WHERE post_id = ? AND user_id = ? AND kind = 'autosave'", [$postId, $userId]);
}

/** @return array<int, array> revisi terbaru lebih dulu (tanpa isi) */
function get_revisions(int $postId): array
{
    return q_all("SELECT r.id, r.title, r.user_id, r.created_at, CHAR_LENGTH(r.content) AS len, u.display_name
        FROM {revisions} r LEFT JOIN {users} u ON u.id = r.user_id
        WHERE r.post_id = ? AND r.kind = 'revision' ORDER BY r.id DESC", [$postId]);
}

function revision_count(int $postId): int
{
    return (int) q_val("SELECT COUNT(*) FROM {revisions} WHERE post_id = ? AND kind = 'revision'", [$postId]);
}

/* ------------------------------------------------------------------
 * Perbandingan (diff) berbasis baris teks, dengan sorotan per kata.
 * ---------------------------------------------------------------- */

/** Ubah HTML menjadi baris teks (satu blok = satu baris). */
function diff_lines(string $html): array
{
    $html = preg_replace('#<(img)\b[^>]*\bsrc="([^"]*)"[^>]*>#i', "\n[gambar: $2]\n", $html) ?? $html;
    $html = preg_replace('#<iframe\b[^>]*\bsrc="([^"]*)"[^>]*>.*?</iframe>#is', "\n[video: $1]\n", $html) ?? $html;
    $html = preg_replace('#<br\s*/?>|</(p|h[1-6]|li|blockquote|pre|figure|figcaption|div|tr|ul|ol|table)>|<hr\b[^>]*>#i', "\n", $html) ?? $html;
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = [];
    foreach (explode("\n", str_replace("\r", '', $text)) as $l) {
        $l = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $l) ?? $l);
        if ($l !== '') {
            $lines[] = $l;
        }
    }
    return $lines;
}

/**
 * Operasi LCS antara dua daftar token.
 * @return array<int, array{0: string, 1: string}>  [op (' ', '-', '+'), token]
 */
function diff_ops(array $a, array $b): array
{
    // Pangkas awal & akhir yang sama agar tabel LCS kecil.
    $pre = 0;
    while ($pre < count($a) && $pre < count($b) && $a[$pre] === $b[$pre]) {
        $pre++;
    }
    $suf = 0;
    while ($suf < count($a) - $pre && $suf < count($b) - $pre && $a[count($a) - 1 - $suf] === $b[count($b) - 1 - $suf]) {
        $suf++;
    }
    $ops = [];
    for ($i = 0; $i < $pre; $i++) {
        $ops[] = [' ', $a[$i]];
    }
    $ma = array_slice($a, $pre, count($a) - $pre - $suf);
    $mb = array_slice($b, $pre, count($b) - $pre - $suf);
    $n = count($ma);
    $m = count($mb);
    if ($n * $m > 2_000_000) {
        foreach ($ma as $t) {
            $ops[] = ['-', $t];
        }
        foreach ($mb as $t) {
            $ops[] = ['+', $t];
        }
    } else {
        $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $L[$i][$j] = $ma[$i] === $mb[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
            }
        }
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($ma[$i] === $mb[$j]) {
                $ops[] = [' ', $ma[$i]];
                $i++;
                $j++;
            } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
                $ops[] = ['-', $ma[$i++]];
            } else {
                $ops[] = ['+', $mb[$j++]];
            }
        }
        while ($i < $n) {
            $ops[] = ['-', $ma[$i++]];
        }
        while ($j < $m) {
            $ops[] = ['+', $mb[$j++]];
        }
    }
    for ($i = count($a) - $suf; $i < count($a); $i++) {
        $ops[] = [' ', $a[$i]];
    }
    return $ops;
}

/** Sorot perbedaan kata antara dua baris. @return array{0: string, 1: string} HTML lama & baru */
function diff_words(string $old, string $new): array
{
    $split = static fn (string $s): array => preg_split('/(\s+)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $o = $n = '';
    foreach (diff_ops($split($old), $split($new)) as [$op, $t]) {
        $t = e($t);
        if ($op === ' ') {
            $o .= $t;
            $n .= $t;
        } elseif ($op === '-') {
            $o .= '<del>' . $t . '</del>';
        } else {
            $n .= '<ins>' . $t . '</ins>';
        }
    }
    return [$o, $n];
}

/**
 * Baris-baris diff siap tampil.
 * @return array<int, array{op: string, html: string}>
 */
function diff_rows(string $oldHtml, string $newHtml): array
{
    $ops = diff_ops(diff_lines($oldHtml), diff_lines($newHtml));
    $rows = [];
    $cnt = count($ops);
    for ($k = 0; $k < $cnt;) {
        if ($ops[$k][0] === ' ') {
            $rows[] = ['op' => ' ', 'html' => e($ops[$k][1])];
            $k++;
            continue;
        }
        // Kumpulkan blok hapus lalu tambah, pasangkan baris untuk sorotan kata.
        $del = $add = [];
        while ($k < $cnt && $ops[$k][0] === '-') {
            $del[] = $ops[$k++][1];
        }
        while ($k < $cnt && $ops[$k][0] === '+') {
            $add[] = $ops[$k++][1];
        }
        $pairs = min(count($del), count($add));
        for ($p = 0; $p < $pairs; $p++) {
            [$o, $n] = diff_words($del[$p], $add[$p]);
            $rows[] = ['op' => '-', 'html' => $o];
            $rows[] = ['op' => '+', 'html' => $n];
        }
        for ($p = $pairs; $p < count($del); $p++) {
            $rows[] = ['op' => '-', 'html' => e($del[$p])];
        }
        for ($p = $pairs; $p < count($add); $p++) {
            $rows[] = ['op' => '+', 'html' => e($add[$p])];
        }
    }
    return $rows;
}

/** Ringkas baris yang tidak berubah menjadi konteks ±2 baris. */
function diff_collapse(array $rows, int $context = 2): array
{
    $n = count($rows);
    $show = array_fill(0, $n, false);
    foreach ($rows as $i => $r) {
        if ($r['op'] !== ' ') {
            for ($k = max(0, $i - $context); $k <= min($n - 1, $i + $context); $k++) {
                $show[$k] = true;
            }
        }
    }
    $out = [];
    $skipped = 0;
    foreach ($rows as $i => $r) {
        if ($show[$i]) {
            if ($skipped) {
                $out[] = ['op' => '…', 'html' => $skipped . ' baris tidak berubah'];
                $skipped = 0;
            }
            $out[] = $r;
        } else {
            $skipped++;
        }
    }
    if ($skipped && $out) {
        $out[] = ['op' => '…', 'html' => $skipped . ' baris tidak berubah'];
    }
    return $out;
}
