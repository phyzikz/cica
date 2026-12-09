<?php

namespace App;

use PDO;

class AllatService
{
    public function __construct(
        private PDO $db,
        private string $uploadUrl,
        private string $uploadDir
    ) {
    }

    public function list(array $query): array
    {
        $sql = 'SELECT a.* FROM allat a';
        $where = [];
        $params = [];

        if (empty($query['minden'])) {
            $where[] = "a.allapot <> 'gazdisodott'";
        }

        if (isset($query['faj']) && $query['faj'] !== '') {
            $where[] = 'a.faj = ?';
            $params[] = (int) $query['faj'];
        }

        $search = $query['q'] ?? $query['nev'] ?? '';
        if ($search !== '') {
            $where[] = 'a.nev LIKE ?';
            $params[] = '%' . $search . '%';
        }

        if (!empty($query['allapot'])) {
            $where[] = 'a.allapot = ?';
            $params[] = $query['allapot'];
        }

        if (!empty($query['nem'])) {
            $nems = array_filter(array_map('trim', explode(',', (string) $query['nem'])));
            $allowed = ['him', 'nosteny', 'ivartalan_him', 'ivartalan_nosteny'];
            $nems = array_values(array_intersect($nems, $allowed));
            if ($nems) {
                $place = implode(',', array_fill(0, count($nems), '?'));
                $where[] = "a.nem IN ($place)";
                foreach ($nems as $n) {
                    $params[] = $n;
                }
            }
        }

        if (isset($query['ivartalan']) && $query['ivartalan'] !== '') {
            if ((int) $query['ivartalan'] === 1) {
                $where[] = "a.nem IN ('ivartalan_him','ivartalan_nosteny')";
            } else {
                $where[] = "a.nem IN ('him','nosteny')";
            }
        }

        if (!empty($query['ismeretlen'])) {
            $where[] = 'a.kor_honap = 0';
        } else {
            if (isset($query['kor_min']) && $query['kor_min'] !== '') {
                $where[] = 'a.kor_honap >= ?';
                $params[] = (int) $query['kor_min'];
            }
            if (isset($query['kor_max']) && $query['kor_max'] !== '') {
                $where[] = 'a.kor_honap <= ?';
                $params[] = (int) $query['kor_max'];
            }
        }

        if (!empty($query['csak_foto'])) {
            $sql .= ' INNER JOIN kep k ON k.allat_id = a.id';
        }

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if (!empty($query['csak_foto'])) {
            $sql .= ' GROUP BY a.id';
        }

        $sql .= ' ORDER BY a.nev ASC';
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        return array_map(fn ($r) => $this->withImagesSummary($r), $rows);
    }

    public function get(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM allat WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }

        return $this->withImages($row);
    }

    public function create(array $data): array
    {
        $st = $this->db->prepare(
            'INSERT INTO allat (faj, nev, nem, kor_honap, chipszam, oltasi_konyv, torzskonyv, fajta, allapot, egeszseg, jellem, egyeb)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $st->execute($this->bindValues($data));
        $id = (int) $this->db->lastInsertId();

        return $this->get($id);
    }

    public function update(int $id, array $data): ?array
    {
        if (!$this->get($id)) {
            return null;
        }
        $st = $this->db->prepare(
            'UPDATE allat SET faj=?, nev=?, nem=?, kor_honap=?, chipszam=?, oltasi_konyv=?, torzskonyv=?, fajta=?, allapot=?, egeszseg=?, jellem=?, egyeb=? WHERE id=?'
        );
        $vals = $this->bindValues($data);
        $vals[] = $id;
        $st->execute($vals);

        return $this->get($id);
    }

    public function delete(int $id): bool
    {
        $kepek = $this->kepFiles($id);
        $st = $this->db->prepare('DELETE FROM allat WHERE id = ?');
        $st->execute([$id]);
        if ($st->rowCount() === 0) {
            return false;
        }
        foreach ($kepek as $f) {
            $this->unlinkFile($f);
        }

        return true;
    }

    public function addKep(int $allatId, string $fajlnev): array
    {
        $cnt = $this->kepCount($allatId);
        if ($cnt >= 5) {
            throw new \RuntimeException('Maximum 5 kép tölthető fel állatonként.');
        }
        $sorrend = $cnt + 1;
        $st = $this->db->prepare('INSERT INTO kep (allat_id, fajlnev, sorrend) VALUES (?,?,?)');
        $st->execute([$allatId, $fajlnev, $sorrend]);
        $id = (int) $this->db->lastInsertId();

        return ['id' => $id, 'allat_id' => $allatId, 'fajlnev' => $fajlnev, 'sorrend' => $sorrend, 'url' => $this->uploadUrl . '/' . $fajlnev];
    }

    public function reorderKepek(int $allatId, array $ids): void
    {
        $st = $this->db->prepare('SELECT id FROM kep WHERE allat_id = ?');
        $st->execute([$allatId]);
        $existing = array_column($st->fetchAll(), 'id');
        $ids = array_map('intval', $ids);
        sort($existing);
        $sorted = $ids;
        sort($sorted);
        if ($existing !== $sorted) {
            throw new \RuntimeException('Érvénytelen képazonosítók.');
        }
        $upd = $this->db->prepare('UPDATE kep SET sorrend = ? WHERE id = ? AND allat_id = ?');
        foreach ($ids as $i => $kid) {
            $upd->execute([$i + 1, $kid, $allatId]);
        }
    }

    public function deleteKep(int $kepId, string $uploadDir): bool
    {
        $st = $this->db->prepare('SELECT * FROM kep WHERE id = ?');
        $st->execute([$kepId]);
        $row = $st->fetch();
        if (!$row) {
            return false;
        }
        $this->db->prepare('DELETE FROM kep WHERE id = ?')->execute([$kepId]);
        $this->unlinkFile($row['fajlnev'], $uploadDir);
        $this->renumberKepek((int) $row['allat_id']);

        return true;
    }

    private function renumberKepek(int $allatId): void
    {
        $st = $this->db->prepare('SELECT id FROM kep WHERE allat_id = ? ORDER BY sorrend ASC');
        $st->execute([$allatId]);
        $upd = $this->db->prepare('UPDATE kep SET sorrend = ? WHERE id = ?');
        foreach ($st->fetchAll() as $i => $row) {
            $upd->execute([$i + 1, $row['id']]);
        }
    }

    private function kepCount(int $allatId): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM kep WHERE allat_id = ?');
        $st->execute([$allatId]);

        return (int) $st->fetchColumn();
    }

    private function kepFiles(int $allatId): array
    {
        $st = $this->db->prepare('SELECT fajlnev FROM kep WHERE allat_id = ?');
        $st->execute([$allatId]);

        return array_column($st->fetchAll(), 'fajlnev');
    }

    private function withImages(array $row): array
    {
        $row = AllatHelper::enrichRow($row);
        $row['kor_szoveg'] = AllatHelper::korSzoveg((int) $row['kor_honap']);
        $st = $this->db->prepare('SELECT * FROM kep WHERE allat_id = ? ORDER BY sorrend ASC');
        $st->execute([$row['id']]);
        $row['kepek'] = array_map(function ($k) {
            $k['url'] = $this->uploadUrl . '/' . $k['fajlnev'];

            return $k;
        }, $st->fetchAll());

        return $row;
    }

    private function withImagesSummary(array $row): array
    {
        $row = AllatHelper::enrichRow($row);
        $row['kor_szoveg'] = AllatHelper::korSzoveg((int) $row['kor_honap']);
        $st = $this->db->prepare('SELECT fajlnev, sorrend FROM kep WHERE allat_id = ? ORDER BY sorrend ASC LIMIT 1');
        $st->execute([$row['id']]);
        $first = $st->fetch();
        $row['boritokep'] = $first ? $this->uploadUrl . '/' . $first['fajlnev'] : null;

        return $row;
    }

    private function bindValues(array $data): array
    {
        return [
            (int) ($data['faj'] ?? 0),
            trim((string) ($data['nev'] ?? '')),
            (string) ($data['nem'] ?? 'him'),
            (int) ($data['kor_honap'] ?? 0),
            self::nullStr($data['chipszam'] ?? null),
            self::nullStr($data['oltasi_konyv'] ?? null),
            self::nullStr($data['torzskonyv'] ?? null),
            self::nullStr($data['fajta'] ?? null),
            (string) ($data['allapot'] ?? 'orokbefogadhato'),
            self::nullStr($data['egeszseg'] ?? null),
            self::nullStr($data['jellem'] ?? null),
            self::nullStr($data['egyeb'] ?? null),
        ];
    }

    private static function nullStr($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return trim((string) $v);
    }

    private function unlinkFile(string $fajlnev, ?string $uploadDir = null): void
    {
        $dir = $uploadDir ?? $this->uploadDir;
        $path = $dir . DIRECTORY_SEPARATOR . $fajlnev;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}