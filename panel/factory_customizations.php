<?php
declare(strict_types=1);

/**
 * Copy only presentation settings from the main bot to a factory child bot.
 * Customer data, invoices, balances, credentials and infrastructure settings
 * are intentionally never copied.
 */
function yazid_factory_copy_customizations(PDO $source, PDO $target): int
{
    $names = ['text_edit', 'button_icons', 'button_styles', 'button_catalog', 'premium_emoji_map', 'panel_appearance'];
    $placeholders = implode(',', array_fill(0, count($names), '?'));

    $select = $source->prepare(
        "SELECT name, value FROM config WHERE scope = 'setting' AND name IN ({$placeholders})"
    );
    $select->execute($names);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC);

    $target->beginTransaction();
    try {
        $delete = $target->prepare(
            "DELETE FROM config WHERE scope = 'setting' AND name IN ({$placeholders})"
        );
        $delete->execute($names);

        $insert = $target->prepare(
            "INSERT INTO config (scope, name, value) VALUES ('setting', ?, ?)"
        );
        foreach ($rows as $row) {
            $insert->execute([(string) $row['name'], $row['value']]);
        }
        $target->commit();
    } catch (Throwable $error) {
        if ($target->inTransaction()) {
            $target->rollBack();
        }
        throw $error;
    }

    return count($rows);
}

/**
 * Open a factory-generated child config in an isolated scope so its variables
 * and PDO handle cannot overwrite the main bot's connection.
 */
function yazid_factory_open_child_pdo(string $configPath): PDO
{
    if (!is_file($configPath) || is_link($configPath)) {
        throw new RuntimeException('فایل تنظیمات ربات نماینده پیدا نشد.');
    }

    $loader = static function (string $path): ?PDO {
        $dbhost = $dbname = $usernamedb = $passworddb = null;
        $pdo = null;
        require $path;
        return $pdo instanceof PDO ? $pdo : null;
    };

    $connection = $loader($configPath);
    if (!$connection instanceof PDO) {
        throw new RuntimeException('اتصال دیتابیس ربات نماینده برقرار نشد.');
    }
    return $connection;
}
