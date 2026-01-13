<?php

declare(strict_types=1);

namespace CLADevs\Minion\entities;

use CLADevs\Minion\Loader;
use CLADevs\Minion\MinionListener;
use CLADevs\Minion\utils\Configuration;
use muqsit\invmenu\InvMenu;
use muqsit\invmenu\transaction\InvMenuTransaction;
use muqsit\invmenu\transaction\InvMenuTransactionResult;
use pocketmine\block\Block;
use pocketmine\block\Air;
use pocketmine\block\tile\Chest;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Human;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\inventory\Inventory;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\AnimatePacket;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

use jojoe77777\FormAPI\SimpleForm;

abstract class MinionEntity extends Human{

    const TAG_PLAYER = "player";
    const TAG_LEVEL = "level";
    const TAG_XYZ = "xyz";
    const TAG_MONEY = "money";
    const TAG_STATUS = "status";
    const TAG_SELL = "sell";

    protected ?string $customName = null;
    protected string $player;

    protected bool $status = true;
    protected bool $sell = false;

    protected int $level = 1;
    protected int $money = 0;

    protected ?Vector3 $chestPosition = null;

    protected bool $openGUI = true;

    abstract protected function handleInventory(Player $attacker): void;

    abstract public static function getMinionType(): string;


    protected function initEntity(CompoundTag $nbt): void{
        parent::initEntity($nbt);
        $this->player = $nbt->getString(self::TAG_PLAYER, "");
        $this->level = $nbt->getInt(self::TAG_LEVEL, 1);
        $this->money = $nbt->getInt(self::TAG_MONEY, 0);
        $this->status = (bool) $nbt->getByte(self::TAG_STATUS, 1); // 使用 getByte 方法並轉換為布爾值，預設為 1
        $this->sell = (bool) $nbt->getByte(self::TAG_SELL, 0); // 使用 getByte 方法並轉換為布爾值，預設為 0
        $xyz = explode(":", $nbt->getString(self::TAG_XYZ, ""));

        if(count($xyz) === 3 && is_numeric($xyz[0]) && is_numeric($xyz[1]) && is_numeric($xyz[2])){
        $this->chestPosition = new Vector3(floatval($xyz[0]), floatval($xyz[1]), floatval($xyz[2]));
    }
        $this->initNameTag();
        $this->setHealth(1);
        $this->setMaxHealth(1);
        $this->setScale((float)Configuration::getSize());
        $this->sendSpawnItems();
    }

    public function saveNBT(): CompoundTag {
        $nbt = parent::saveNBT();
        $nbt->setString(self::TAG_PLAYER, $this->player);
        $nbt->setString(self::TAG_XYZ, $this->chestPosition === null ? "" : ($this->chestPosition->x . ":" . $this->chestPosition->y . ":" . $this->chestPosition->z));
        $nbt->setByte(self::TAG_STATUS, $this->status ? 1 : 0); // 將布爾值轉換為整數
        $nbt->setByte(self::TAG_SELL, $this->sell ? 1 : 0); // 將布爾值轉換為整數
        $nbt->setInt(self::TAG_LEVEL, $this->level);
        $nbt->setInt(self::TAG_MONEY, $this->money);
        return $nbt;
    }
    
    

    public function initNameTag(): void{
        if($this->customName === null){
            $this->customName = "§f> §b[苦命礦工] "."§f<"."\n"."§6".$this->player."是我の主人";
        }
        $this->setNameTag($this->customName);
        $this->setNameTagAlwaysVisible();
    }

    public function attack(EntityDamageEvent $source): void{
        if($source instanceof EntityDamageByEntityEvent){
            $attacker = $source->getDamager();

            if($attacker instanceof Player){
                if(Loader::getInstance()->isInRemove($attacker)){
                    $this->flagForDespawn();
                    $attacker->sendMessage(TextFormat::GREEN . "- 已回收 " . $this->player . "的[苦命礦工]");
                    return;
                }
                if($this->openGUI){
                    if($attacker->getName() !== $this->player){
                        if(!$attacker->hasPermission("minion.open.others")){
                            $attacker->sendMessage(TextFormat::RED . "你不是我的主人! 走開!");
                            return;
                        }
                    }
                    $this->handleInventory($attacker);
                }
            }
        }
    }

    public function sendSpawnItems(): void{
        /*
        $this->getArmorInventory()->setHelmet(VanillaItems::PLAYER_HEAD());
        $this->getArmorInventory()->setChestplate(VanillaItems::LEATHER_TUNIC());
        $this->getArmorInventory()->setLeggings(VanillaItems::LEATHER_PANTS());
        $this->getArmorInventory()->setBoots(VanillaItems::LEATHER_BOOTS());
        */
    }


    public function breakBlock(Block $block): bool {
        if ($this->chestPosition === null) {
            return false;
        }
    
        $success = false;
        $tile = $this->getWorld()->getTile($this->chestPosition);
    
        if ($tile instanceof Chest) {
            $inv = $tile->getInventory();
            $smeltLevel = Configuration::getSmeltLevel();
    
            if (Configuration::isNormalPickaxe() || (strtolower((string)$smeltLevel) !== "n" && $this->getLevel() >= $smeltLevel)) {
                if ($this->sell) {
                    // 不添加掉落物到箱子中，直接設置方塊為空氣
                    $this->getWorld()->setBlock($block->getPosition(), VanillaBlocks::AIR(), true);
                    $success = true;
                } else {
                    // 添加掉落物到箱子中
                    foreach ($block->getDropsForCompatibleTool($this->getInventory()->getItemInHand()) as $drop) {
                        $inv->addItem($drop);
                    }
                    $success = true;
                }
            }
        }
    
        if ($success) {
            $this->getWorld()->broadcastPacketToViewers($this->getPosition(), AnimatePacket::create($this->id, AnimatePacket::ACTION_SWING_ARM));
            $this->getWorld()->setBlock($block->getPosition(), VanillaBlocks::AIR(), true);
        }
    
        return $success;
    }
    

/*
    public function breakBlock(Block $block): bool {
    if ($this->chestPosition === null) {
        return false;
    }

    $success = false;
    $tile = $this->getWorld()->getTile($this->chestPosition);

    if ($tile instanceof Chest) {
        $inv = $tile->getInventory();
        $smeltLevel = Configuration::getSmeltLevel();

        if (Configuration::isNormalPickaxe() || (strtolower((string)$smeltLevel) !== "n" && $this->getLevel() >= $smeltLevel)) {
            if ($this->sell) {
                // 不添加掉落物到箱子中，直接設置方塊為空氣
                $this->getWorld()->setBlock($block->getPosition(), VanillaBlocks::AIR(), true);
                $success = true;
            } else {
                // 添加掉落物到箱子中
                foreach ($block->getDropsForCompatibleTool($this->getInventory()->getItemInHand()) as $drop) {
                    $inv->addItem($drop);
                }
                $success = true;
            }
        }
    }

    if ($success) {
        $this->getWorld()->broadcastPacketToViewers($this->getPosition(), AnimatePacket::create($this->id, AnimatePacket::ACTION_SWING_ARM));
        $this->getWorld()->setBlock($block->getPosition(), VanillaBlocks::AIR(), true);
    }

    return $success;
}
*/

    public function getPlayer(): ?string{
        return $this->player;
    }

    public function getLevel(): int{
        return $this->level;
    }
    public function getLookingBlocksByLevel(int $level): array {
        $range = 1;
        if ($level >= 4) {
            $range = 2;
        }
        if ($level >= 5) {
            $range = 3;
        }
        return $this->getLookingBlocks($range);
    }
    
    public function getLookingBlocks(int $range): array {
        $blocks = [];
        $position = clone $this->getPosition();
        $direction = $this->getDirectionVector();
        
        for ($i = 1; $i <= $range; $i++) {
            $currentPosition = $position->addVector($direction->multiply($i));
            $block = $this->getWorld()->getBlock($currentPosition);
            if (!$block instanceof Air) {
                $blocks[] = $block;
            }
        }
        
        return $blocks;
    }
    

/*
    public function getLookingBlock(): Block{
        return $this->getWorld()->getBlock(clone $this->getPosition()->addVector($this->getDirectionVector()->multiply(1)));
    }
*/

    public function getLookingBehind(): Block{
        return $this->getWorld()->getBlock(clone $this->getPosition()->addVector($this->getDirectionVector()->multiply(-1))->add(0, 1, 0));
    }

    public function isChestLinked(): bool{
        return $this->chestPosition !== null;
    }

    public function setChestPosition(?Vector3 $chestPosition): void{
        $this->chestPosition = $chestPosition;
    }
	
	public function getChestCoordinates(): string {
    if(!$this->isChestLinked()) {
        return "未連結";
    }
    $coord =  "X: " . $this->chestPosition->x . " ";
    $coord .= "Y: " . $this->chestPosition->y . " ";
    $coord .= "Z: " . $this->chestPosition->z . " ";
    return $coord;
}

	public function getMainInventory(Player $player): void {
    $form = new SimpleForm(function (Player $player, ?int $data) {
        if ($data === null) {
            return;
        }

        switch ($data) {
            case 0:
                if ($this->isFlaggedForDespawn()) {
                    return;
                }
                MinionListener::getInstance()->removeLinkable($player);
                $this->flagForDespawn();
                $player->getInventory()->addItem(Loader::getInstance()->asMinionItem(static::getMinionType(), $player, $this->getLevel()));
                break;

            case 1:
                if ($this->getLookingBehind() instanceof \pocketmine\block\Chest) {
                    $player->sendMessage(TextFormat::RED . "§l§c- 請破壞[苦命礦工]身後的箱子,並重新放置+連結 即可");
                    return;
                }
                if (MinionListener::getInstance()->isLinkable($player)) {
                    $player->sendMessage(TextFormat::RED . "§l- 你已進入連結模式 ");
                    return;
                }
                MinionListener::getInstance()->addLinkable($player, $this);
                $player->sendMessage(TextFormat::LIGHT_PURPLE . "§l§c- 請選擇要連結的箱子");
                break;
        }
    });
            $form->setTitle("§l§0苦命礦工管理");
            $form->addButton(TextFormat::RED . "回收苦命礦工");
            $form->addButton(TextFormat::DARK_GREEN . "連結箱子\n" . TextFormat::YELLOW . "狀態: " . TextFormat::WHITE . ($this->isChestLinked() ? "已連結" : "未連結") . "\n" . TextFormat::YELLOW . "坐標: " . TextFormat::WHITE . $this->getChestCoordinates());
            $player->sendForm($form);
         }
}
