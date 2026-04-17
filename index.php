<?php

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/init.php';

use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;

class ImageService
{
    private ImageHash $hasher;

    public function __construct(private SQLite3 $db, private int $threshold = 5)
    {
        $this->hasher = new ImageHash(new PerceptualHash());
    }

    /**
     * @param string $path
     * @param string $categoryName
     * @return void
     */
    public function insertImageWithCategoryName(string $path, string $categoryName): void
    {
        static $categoryCache = [];

        $categoryName = trim(strtolower($categoryName));
        if (!isset($categoryCache[$categoryName])) {
            $stmt = $this->db->prepare("SELECT id FROM categories WHERE name = :name");
            $stmt->bindValue(':name', $categoryName);
            $result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

            if ($result) {
                $categoryId = $result['id'];
            } else {
                $stmt = $this->db->prepare("INSERT INTO categories (name) VALUES (:name)");
                $stmt->bindValue(':name', $categoryName);
                $stmt->execute();

                $categoryId = $this->db->lastInsertRowID();
            }

            $categoryCache[$categoryName] = $categoryId;
        }

        $this->insertImageWithCategoryID($path, $categoryCache[$categoryName]);
    }

    /**
     * @param string $path
     * @param int $categoryId
     * @return void
     */
    public function insertImageWithCategoryID(string $path, int $categoryId): void
    {
        $phash = $this->calculateHash($path);
        $phashPrefix = substr($phash, 0, 4);

        $stmt = $this->db->prepare("
            INSERT INTO images (path, phash_prefix, phash, category_id, created_at)
            VALUES (:path, :phash_prefix, :phash, :category_id, :created_at)
        ");

        $stmt->bindValue(':path', $path);
        $stmt->bindValue(':phash_prefix', $phashPrefix);
        $stmt->bindValue(':phash', $phash);
        $stmt->bindValue(':category_id', $categoryId, SQLITE3_INTEGER);
        $stmt->bindValue(':created_at', date('Y-m-d H:i:s'));

        $stmt->execute();
    }

    /**
     * @param string $imagePath
     * @return array|null
     */
    public function findBestMatch(string $imagePath): ?array
    {
        return $this->findBestMatchByPHash($this->calculateHash($imagePath));
    }

    /**
     * @param string $imagePath
     * @return string
     */
    private function calculateHash(string $imagePath): string
    {
        return str_pad($this->hasher->hash(__DIR__ . $imagePath)->toHex(), 16, '0', STR_PAD_LEFT);
    }

    /**
     * @param string $prefix
     * @return array
     */
    private function getCandidatesByPrefix(string $prefix): array
    {
        $stmt = $this->db->prepare("
            SELECT id, phash, category_id
            FROM images
            WHERE phash_prefix = :prefix
            LIMIT 1000
        ");
        $stmt->bindValue(':prefix', $prefix);
        $result = $stmt->execute();

        $rows = [];
        if ($result === false) {
            return $rows;
        }
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }

        return $rows;
    }


    /**
     * @param string $phash
     * @return array|null
     */
    private function findBestMatchByPHash(string $phash): ?array
    {
        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach ($this->getCandidatesByPrefix(substr($phash, 0, 4)) as $candidate) {
            $distance = $this->hammingDistanceHex($phash, $candidate['phash']);
            echo sprintf('Distance of image ID #%d: %d', $candidate['id'], $distance) . PHP_EOL;

            if ($distance <= $this->threshold && $distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * @param string $hash1
     * @param string $hash2
     * @return int
     */
    private function hammingDistanceHex(string $hash1, string $hash2): int
    {
        $bin1 = hex2bin($hash1);
        $bin2 = hex2bin($hash2);

        $distance = 0;

        for ($i = 0; $i < strlen($bin1); $i++) {
            $xor = ord($bin1[$i]) ^ ord($bin2[$i]);
            $distance += substr_count(decbin($xor), '1');
        }

        return $distance;
    }
}

$imageList = require __DIR__ . '/imageList.php';

$imageKeyToFind = 'forest-cropped';
$imageToFind = $imageList[$imageKeyToFind];
unset($imageList[$imageKeyToFind]);

$imageService = new ImageService(initDb());
foreach ($imageList as $imageItem) {
    $imageService->insertImageWithCategoryName($imageItem['path'], $imageItem['category']);
}

$bestMatchResult = $imageService->findBestMatch($imageToFind['path']);
echo PHP_EOL . 'Best Match Result:' . PHP_EOL;
var_dump($bestMatchResult);

if ($bestMatchResult === null) {
    $imageService->insertImageWithCategoryName($imageToFind['path'], 'forest');
} else {
    $imageService->insertImageWithCategoryID($imageToFind['path'], $bestMatchResult['category_id']);
}
