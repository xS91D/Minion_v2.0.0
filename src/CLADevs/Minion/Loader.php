<?php

namespace CLADevs\Minion;

use CLADevs\Minion\entities\MinionEntity;
use CLADevs\Minion\entities\types\MinerMinion;
use muqsit\invmenu\InvMenuHandler;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\entity\EntityDataHelper;
use pocketmine\entity\EntityFactory;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use pocketmine\utils\SingletonTrait;
use pocketmine\utils\TextFormat;
use pocketmine\world\World;

use jojoe77777\FormAPI\SimpleForm;

class Loader extends PluginBase{
    use SingletonTrait;

    private array $removeTap = [];

    private array $minions = [];

    public $data;
    
    public function onLoad(): void{
        self::setInstance($this);
        foreach(array_keys($this->getResources()) as $path){
            $this->saveResource($path);
        }
    }

    public function onEnable(): void{
        //if(!InvMenuHandler::isRegistered()) InvMenuHandler::register($this);
        EntityFactory::getInstance()->register(MinerMinion::class, function(World $world, CompoundTag $nbt): MinerMinion{
            return new MinerMinion(EntityDataHelper::parseLocation($nbt, $world), MinerMinion::parseSkinNBT($nbt), $nbt);
        }, ["MinerMinion"]);
        /*
        EntityFactory::getInstance()->register(FarmerMinion::class, function(World $world, CompoundTag $nbt): FarmerMinion{
            return new FarmerMinion(EntityDataHelper::parseLocation($nbt, $world), FarmerMinion::parseSkinNBT($nbt), $nbt);
        }, ["FarmerMinion"]);
        */
        $this->data = new Config($this->getDataFolder() . "data.yml", Config::YAML);
        $this->getServer()->getPluginManager()->registerEvents(new MinionListener(), $this);
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
        if (!isset($args[1]) && (!$sender instanceof Player || !isset($args[0]))) {
            return false;
        }

        // 添加 'my' 指令處理邏輯
        if ($sender instanceof Player && strtolower($args[0]) === "my") {
            $this->showMinionForm($sender);
            return true;
        }

        if ($sender instanceof Player && isset($args[0]) && in_array(strtolower($args[0]), ["rm", "remove", "forceremove"])) {
            if ($this->isInRemove($sender)) {
                $sender->sendMessage(TextFormat::GREEN . "You have left the minion removable mode.");
                unset($this->removeTap[$sender->getName()]);
                return true;
            }
            $sender->sendMessage(TextFormat::GREEN . "You have entered minion removable mode.");
            $sender->sendMessage(TextFormat::YELLOW . "To disable repeat same command.");
            $this->removeTap[$sender->getName()] = $sender;
            return true;
        }

        $player = $sender;
        if (isset($args[1]) && (!$player = $this->getServer()->getPlayerByPrefix($args[1]))) {
            $sender->sendMessage(TextFormat::RED . "That player could not be found.");
            return false;
        }

        $type = $args[0];
        $type = match (strtolower($type)) {
            "miner", "m" => MinerMinion::getMinionType(),
            default => null,
        };

        if ($type === null) {
            $sender->sendMessage(TextFormat::RED . "Unknown type: " . $args[0]);
            return false;
        }

        if ($player instanceof Player) {
            $player->getInventory()->addItem($this->asMinionItem($type, $player));
            $sender->sendMessage(TextFormat::GREEN . "Given " . $player->getName() . " $type minion spawner.");
        }

        return true;
    }

    //苦命礦工物品(生成書)
    public function asMinionItem(string $type, Player $sender, int $level = 1, string $xyz = "n", int $money = 0): Item {
        $path = $this->getDataFolder() . "/minions/$type.yml";
    
        if (file_exists($path)) {
            $config = new Config($path, Config::YAML);
            $data = $config->getNested("item");
            $item = StringToItemParser::getInstance()->parse($data["item"]);
            $item->setCustomName(TextFormat::colorize($data["name"]));
            $item->setLore(array_map(fn(string $value) => TextFormat::colorize($value), $data["lore"]));
            
            $nbt = $item->getNamedTag();
            $nbt->setString("summon", $type);
            $nbt->setString(MinionEntity::TAG_PLAYER, $sender->getName());
            $nbt->setString(MinionEntity::TAG_XYZ, $xyz);
            $nbt->setInt(MinionEntity::TAG_LEVEL, $level);
            $nbt->setInt(MinionEntity::TAG_MONEY, $money);
            
            $item->setNamedTag($nbt);
            return $item;
        }
        
        return VanillaItems::AIR();
    }

    private function showMinionForm(Player $player): void {
    $data = $this->getData($player);

    if (!isset($data['minions'])) {
        return; // 如果沒有礦工數據，則不進行任何操作
    }

    $form = new SimpleForm(function (Player $player, $selectedMinion = null) use ($data) {
        if ($selectedMinion === null) {
            return; // 表單被關閉
        }

        // 獲取選中的機器人
        $minionData = $data['minions'][$selectedMinion];
        $type = $minionData['type'];
        $level = $minionData['level'];
        $money = $minionData['money'];

        // 獲取礦工道具並設置名稱
        $item = $this->asMinionItem($type, $player, $level, "n", $money);
        $item->setCustomName("§l先召喚我後,再收回重新召喚一遍即可");
        // 添加到玩家背包
        $player->getInventory()->addItem($item);

        // 移除已領取的數據
        unset($data['minions'][$selectedMinion]);
        $this->saveData($player, $data);

        $player->sendMessage("§l§e[系統] >>> 你已成功領取[苦命礦工]");
    });

    $form->setTitle("§l§f系統");
    $form->setContent("§l§0請選擇你遺失的[苦命礦工]");

    foreach ($data['minions'] as $key => $minionData) {
        $type = $minionData['type'];
        $level = $minionData['level'];

        $form->addButton("§l§0類型: {$type}\n§l§0等級: Lv.{$level}", -1, "", $key);
    }

    $player->sendForm($form);
}


    public function isInRemove(Player $player): bool{
        return isset($this->removeTap[$player->getName()]);
    }

    public function getData(Player $player): array {
        return $this->data->get(strtolower($player->getName()), []);
    }

    public function saveData(Player $player, array $data): void {
        $this->data->set(strtolower($player->getName()), $data);
        $this->data->save();
    }

    public function clearData(Player $player): void {
        $this->data->remove(strtolower($player->getName()));
        $this->data->save();
    }

}
