<?php

declare(strict_types=1);

namespace CLADevs\Minion\entities\types;

use CLADevs\Minion\MinionListener;
use CLADevs\Minion\Loader;
use CLADevs\Minion\entities\MinionEntity;
use CLADevs\Minion\utils\Configuration;
use pocketmine\block\Air;
use pocketmine\block\Chest;
use pocketmine\block\BlockTypeIds;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use jojoe77777\FormAPI\SimpleForm;
use pocketmine\block\VanillaBlocks;

use EconomySystem\Main as EconomySystem;

class MinerMinion extends MinionEntity{

    public static function getMinionType(): string{
        return "Miner";
    }

    public function initNameTag(): void{
        $this->customName = "§f> §b[苦命礦工] "."§f<"."\n"."§6".$this->player."是我の主人";
        parent::initNameTag();
    }

    public function getMineTime(): int{
        return Configuration::getMineTime($this->getLevel());
    }


    public function getCost(int $level = 1): int{
        return Configuration::getLevelCost($level);
    }

    public function sendSpawnItems(): void{
        $item = VanillaItems::GOLDEN_PICKAXE();
        $item->addEnchantment(new \pocketmine\item\enchantment\EnchantmentInstance(\pocketmine\data\bedrock\EnchantmentIdMap::getInstance()->fromId(17), 2));
        $this->getInventory()->setItemInHand($item);
        parent::sendSpawnItems();
    }
    public function entityBaseTick(int $tickDiff = 1): bool {
        $update = parent::entityBaseTick($tickDiff);
    
        // Check if the minion falls into the void
        if ($this->getPosition()->getY() < 0) {
            $this->saveMinionData();
            $this->flagForDespawn();
        }
    
        if ($this->status && Server::getInstance()->getTick() % $this->getMineTime() == 0) {
            // 檢查後面是否有箱子
            if (($block = $this->getLookingBehind()) instanceof Chest) {
                $this->chestPosition = $block->getPosition();
            }
    
            // 更新座標
            if ($this->chestPosition !== null) {
                $block = $this->getWorld()->getBlock($this->chestPosition);
                if (!$block instanceof Chest) {
                    $this->chestPosition = null;
                }
            }
    
            // 挖掘方塊
            $blocks = $this->getLookingBlocksByLevel($this->getLevel());
            $allowedBlocks = Configuration::getListBlocks(); // 獲取允許的方塊列表
            foreach ($blocks as $lookingBlock) {
                if ($lookingBlock !== null) {
                    $blockTypeId = $lookingBlock->getTypeId();
                    $sellPrices = Configuration::getSellPrices(); // 獲取配置中的賣價列表
    
                    // 檢查是否在允許的方塊列表中
                    $blockAliases = [
                        BlockTypeIds::COBBLESTONE => 'cobblestone',
                        BlockTypeIds::COAL_ORE => 'coal_ore',
                        BlockTypeIds::COPPER_ORE => 'copper_ore',
                        BlockTypeIds::DIAMOND_ORE => 'diamond_ore',
                        BlockTypeIds::EMERALD_ORE => 'emerald_ore',
                        BlockTypeIds::GOLD_ORE => 'gold_ore',
                        BlockTypeIds::IRON_ORE => 'iron_ore',
                        BlockTypeIds::LAPIS_LAZULI_ORE => 'lapis_lazuli_ore',
                        BlockTypeIds::REDSTONE_ORE => 'redstone_ore',
                        BlockTypeIds::AMETHYST => 'amethyst',
                    ];
    
                    if ($this->isChestLinked()) {
                        if (isset($blockAliases[$blockTypeId]) && in_array($blockAliases[$blockTypeId], $allowedBlocks)) {
                            if (isset($sellPrices[$blockAliases[$blockTypeId]])) {
                                $price = $sellPrices[$blockAliases[$blockTypeId]];
                                if ($this->sell) {
                                    $this->money += $price; // 增加金幣數量
                                    $this->breakBlock($lookingBlock);
                                } else {
                                    // 自動回收功能關閉，仍執行挖掘操作
                                    $this->breakBlock($lookingBlock);
                                }
                            }
                        }
                    }
                }
            }
        }
        return $update;
    }

    protected function showMainForm(Player $player): void {
        $form = new SimpleForm(function (Player $player, ?int $data) {
            if ($data === null) {
                return;
            }
    
            switch ($data) {
                case 0: // 連結箱子
                    $this->showLinkChestForm($player);
                    break;
                case 1: // 回收機器人
                    $this->handleRecycle($player);
                    break;
                case 2: // 升級管理
                    $this->showUpgradeForm($player);
                    break;
                case 3: // 設置機器人運作
                    $this->toggleStatus($player);
                    break;
                case 4: // 開啟自動回收功能
                    $this->toggleSell($player);
                    break;
                case 5: // 領取回收金幣
                    $this->collectMoney($player);
                    break;
            }
        });
    
        $status = $this->status ? "運作" : "停止";
        $sell = $this->sell ? "開啟" : "關閉";

        $form->setTitle("§l§0{苦命礦工]主選單");
        $form->addButton("§l§0連結箱子\n(座標: {$this->getChestCoordinates()})",0,"textures/blocks/chest_front");
        $form->addButton("§l§0回收礦工\n(狀態: 可回收)",0,"textures/ui/icon_trash");
        $form->addButton("§l§0升級礦工\n(等級: Lv.{$this->level})",0,"textures/ui/pyramid_level_4");
        $form->addButton("§l§0運作管理\n(狀態: {$status})",0,"textures/ui/icon_setting");
        $form->addButton("§l§0開啟自動回收\n(狀態: {$sell})",0,"textures/ui/icon_best3");
        $form->addButton("§l§0領取回收金幣\n(可領取金額: {$this->money}$)",0,"textures/ui/MCoin");
        $player->sendForm($form);
    }
    
    protected function showLinkChestForm(Player $player): void {
        $form = new SimpleForm(function (Player $player, ?int $data) {
            if ($data === null) {
                return;
            }

            switch ($data) {
                case 0: // 連結箱子邏輯
                    if ($this->getLookingBehind() instanceof \pocketmine\block\Chest) {
                        $player->sendMessage("§l§c- 請破壞[苦命礦工]身後的箱子,並重新放置+連結 即可");
                        return;
                    }
                    if (MinionListener::getInstance()->isLinkable($player)) {
                        $player->sendMessage("§l- 你已進入連結模式 ");
                        return;
                    }
                    MinionListener::getInstance()->addLinkable($player, $this);
                    $player->sendMessage("§l§c- 請選擇要連結的箱子");
                    break;
                case 1: // 返回主菜单
                    $this->showMainForm($player);
                    break;
            }
        });

        $form->setTitle("§l§0連結箱子");
        $form->setContent(TextFormat::YELLOW . "狀態: " . TextFormat::WHITE . ($this->isChestLinked() ? "已連結" : "未連結") . "\n" . TextFormat::YELLOW . "坐標: " . TextFormat::WHITE . $this->getChestCoordinates());
        $form->addButton("§l§0連結箱子",0,"textures/blocks/chest_front");
        $form->addButton("§l§0返回",0,"textures/ui/refresh_light");
        $player->sendForm($form);
    }
    
    protected function toggleStatus(Player $player): void {
        $this->status = !$this->status;
        $statusMessage = $this->status ? "§e[開始]" : "§e[停止]";
        $player->sendMessage("§l§a- 礦工已{$statusMessage}§a運作");
    }

    protected function toggleSell(Player $player): void {
        if($this->level >= Configuration::getAutoSellLevel() ){
        $this->sell = !$this->sell;
        $sell = $this->sell ? "§e[啟動]" : "§e[關閉]";
        $player->sendMessage("§l§a- 已{$sell}§a自動回收功能");
        }else{
        $player->sendMessage("§l§c- 此功能至少需要Lv.".Configuration::getAutoSellLevel()."才可以使用");
        }
}

    protected function collectMoney(Player $player): void {
        $player->sendMessage("§l§f- 已新增{$this->money}"."$"."到你的帳戶");
        EconomySystem::getInstance()->addMoney($player, 1, $this->money);
        $this->money = 0;
    }

    protected function handleRecycle(Player $player): void {
        if ($this->isFlaggedForDespawn()) {
            $player->sendMessage("§l§c- [苦命礦工]已回收");
            return;
        }
        MinionListener::getInstance()->removeLinkable($player);
        $this->flagForDespawn();
        $player->getInventory()->addItem(Loader::getInstance()->asMinionItem(static::getMinionType(), $player, $this->getLevel()));
        $player->sendMessage("§l§a- [苦命礦工]已回收");
    }
    
    protected function showUpgradeForm(Player $player): void {
        $lvl = $this->getLevel();
        $cost = $this->getCost($lvl);
    
        $name = strtolower($player->getName());
        $form = new SimpleForm(function (Player $player, ?int $data) use ($lvl, $cost, $name) {
            if ($data === null) {
                return;
            }
    
            switch ($data) {
                case 0: // 升級按鈕
                    if ($lvl >= Configuration::getMaxLevel()) {
                        $player->sendMessage("§l§a- 等級已到上限");
                        return;
                    }
    
                    if(EconomySystem::getInstance()->getBalance($player, 2) < $cost){
                        $player->sendMessage("§l§c!!! 銀幣不足 !!!");
                        return;
                    }

                    $this->level++;
                    $player->sendMessage("§l§a- 已將等級提升到Lv." . $this->getLevel()."\n".Configuration::getLevelMessage($this->getLevel()));
                    EconomySystem::getInstance()->reduceMoney($player, 2, $cost);
                    break;
            }
        });
    
        $form->setTitle("§l§0升級管理");
        $form->setContent("§l§b目前等級: §l§e" . $lvl . "\n" . 
                          "§l§b所需銀幣: §l§e" . "$" . $cost);
        $form->addButton("§l§0升級",0,"textures/ui/pyramid_level_4");
        $form->addButton("§l§0返回",0,"textures/ui/refresh_light");
        $player->sendForm($form);
    }
    
    protected function handleInventory(Player $attacker): void {
        $this->showMainForm($attacker);
    }

    private function saveMinionData(): void {
        $player = Server::getInstance()->getPlayerByPrefix($this->player);
        if ($player === null) {
            return; 
        }
    
        $data = Loader::getInstance()->getData($player);
        $minionData = [
            'type' => static::getMinionType(),
            'level' => $this->getLevel(),
            'status' => $this->status,
            'sell' => $this->sell,
            'money' => $this->money
        ];
    
        $playerName = strtolower($player->getName());
    
        $existingMinions = $data['minions'] ?? [];
        $minionCount = count($existingMinions);
    
        $minionKey = $minionCount + 1;
        $data['minions'][$minionKey] = $minionData;
    
        Loader::getInstance()->saveData($player, $data);
    }
    

}