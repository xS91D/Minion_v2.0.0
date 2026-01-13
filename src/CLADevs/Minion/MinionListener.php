<?php

declare(strict_types=1);

namespace CLADevs\Minion;

use CLADevs\Minion\entities\MinionEntity;
use CLADevs\Minion\entities\types\FarmerMinion;
use CLADevs\Minion\entities\types\MinerMinion;
use CLADevs\Minion\utils\Configuration;
use pocketmine\block\Chest;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;
use pocketmine\utils\SingletonTrait;
use pocketmine\utils\TextFormat;

class MinionListener implements Listener{
    use SingletonTrait;

    /** @var MinionEntity[] */
    public array $linkable = [];

    public function __construct(){
        self::setInstance($this);
    }

    public function isLinkable(Player $player): bool{
        return isset($this->linkable[$player->getName()]);
    }

    public function addLinkable(Player $player, MinionEntity $minion): bool{
        $overwrite = false;
        if($this->isLinkable($player)){
            $overwrite = true;
        }
        $this->linkable[$player->getName()] = $minion;
        return $overwrite;
    }

    public function removeLinkable(Player $player): void{
        if($this->isLinkable($player)) unset($this->linkable[$player->getName()]);
    }

    public function onJoin(PlayerJoinEvent $e): void {
        $player = $e->getPlayer();
    
        $data = Loader::getInstance()->getData($player);
    
        if (isset($data['minions']) && count($data['minions']) > 0) {
            $player->sendMessage("§l§e[系統] >>> 你有遺失的[苦命礦工]，請輸入 /minion my 來進行領取");
        }
    }


    public function onInteract(PlayerInteractEvent $e): void{
        $player = $e->getPlayer();
        $item = $e->getItem();
        $dnbt = $item->getNamedTag();

        if($dnbt->getTag("summon") and !$e->isCancelled()){
            if(in_array($player->getWorld()->getFolderName(), Configuration::getNotAllowWorlds())){
                $player->sendMessage(TextFormat::RED . "§l- 無法於此世界放置");
                return;
            }

            //Spawn Minion
            $nbt = new CompoundTag();
            /*
            等級
            主人
            機器人金庫
            座標
            */
            $nbt->setInt(MinionEntity::TAG_LEVEL, $dnbt->getInt(MinionEntity::TAG_LEVEL, 1));
            $nbt->setString(MinionEntity::TAG_PLAYER, $player->getName());
            $nbt->setInt(MinionEntity::TAG_MONEY, 0); // 使用 setInt 設置初始金錢
            $nbt->setString(MinionEntity::TAG_XYZ, $dnbt->getString(MinionEntity::TAG_XYZ, ""));
            $nbt->setByte(MinionEntity::TAG_STATUS, 1); // 使用 setByte 設置初始狀態
            $nbt->setByte(MinionEntity::TAG_SELL, 0); // 使用 setByte 設置初始自動回收狀態
            $loc = clone $player->getLocation();
            $loc->yaw = (90 + ($player->getHorizontalFacing() * 90)) % 360;
            $entity = match($dnbt->getString("summon")){
                MinerMinion::getMinionType() => new MinerMinion($loc, $player->getSkin(), $nbt),
                default => null
            };
            if($entity !== null){
                $entity->spawnToAll();
                $item->setCount($item->getCount() - 1);
                $player->getInventory()->setItemInHand($item);
            }
        }

        if($this->isLinkable($player)){
            $block = $e->getBlock();
            if(!$block instanceof Chest){
                $player->sendMessage(TextFormat::RED . "§l- 請點擊箱子");
                return;
            }
            $entity = $this->linkable[$player->getName()];
            if($entity instanceof MinionEntity){
                $entity->setChestPosition($block->getPosition());
            }
            $this->removeLinkable($player);
            $player->sendMessage(TextFormat::GREEN . "§l- 連結成功");
            $e->cancel();
        }
    }
}
