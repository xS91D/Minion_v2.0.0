<?php

declare(strict_types=1);

namespace CLADevs\Minion\utils;

use CLADevs\Minion\Loader;
use pocketmine\utils\Config;

class Configuration{

    public static function getConfig(): Config{
        return Loader::getInstance()->getConfig();
    }

    public static function getSellPrices(): array {
        return self::getConfig()->get("sell", []);
    }

    public static function allowRandomNames(): bool{
        return self::getConfig()->get("random-names", true);
    }

    public static function getNames(): array{
        return self::getConfig()->get("names", []);
    }

    public static function getNotAllowWorlds(): array{
        return self::getConfig()->get("worlds", []);
    }

    public static function getSize(): float|int{
        return self::getConfig()->get("size", 0.8);
    }

    public static function isNormalPickaxe(): bool{
        return self::getConfig()->getNested("blocks.normal", true);
    }

    public static function getListBlocks(): array{
        return self::getConfig()->getNested("blocks.list", []);
    }

    public static function getLevelCost(int $level = 1): int{
        return self::getConfig()->getNested("cost.$level", 10);
    }

    public static function getLevelMessage(int $level = 1): string{
        return self::getConfig()->getNested("level-message.$level", "");
    }

    public static function getBreakRange(int $level = 1): int{
        return self::getConfig()->getNested("range.$level", 1);
    }

    public static function getMineTime(int $level = 1): int{
        return self::getConfig()->getNested("time.$level", 1);
    }

    public static function getMaxLevel(): int{
        return self::getConfig()->getNested("level.max", 3);
    }

    public static function getSmeltLevel(): int{
        return self::getConfig()->getNested("level.auto-smelt", 2);
    }

    public static function getAutoSellLevel(): int{
        return self::getConfig()->getNested("level.auto-sell", 3);
    }
}
