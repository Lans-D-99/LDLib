<?php
/*****************************************************************************
 * This file is part of LDLib and subject to the Version 2.0 of the          *
 * Apache License, you may not use this file except in compliance            *
 * with the License. You may obtain a copy of the License at :               *
 *                                                                           *
 *                http://www.apache.org/licenses/LICENSE-2.0                 *
 *                                                                           *
 * Unless required by applicable law or agreed to in writing, software       *
 * distributed under the License is distributed on an "AS IS" BASIS,         *
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.  *
 * See the License for the specific language governing permissions and       *
 * limitations under the License.                                            *
 *                                                                           *
 *                Author: Lans.D <lans.d.99@protonmail.com>                  *
 *                                                                           *
 *****************************************************************************/
namespace LDLib\Discord;

use LDLib\Cache\LDValkey;
use LDLib\Client\WSClient;
use LDLib\ConnectionPool;
use LDLib\Database\LDPDO;
use LDLib\Discord\Context\AutocompleteResponseContext;
use LDLib\Discord\Context\GuildMemberAddContext;
use LDLib\Discord\Context\GuildMemberRemoveContext;
use LDLib\Discord\Context\GuildMemberUpdateContext;
use LDLib\Discord\Context\MessageCreateContext;
use LDLib\Discord\Context\MessageReactionAddContext;
use LDLib\Discord\Context\MessageReactionRemoveContext;
use LDLib\Discord\Context\MessageUpdateContext;
use LDLib\Discord\Context\ModalResponseContext;
use LDLib\Discord\Context\MsgComponentResponseContext;
use LDLib\Discord\Context\SlashCommandContext;
use LDLib\Discord\Context\ThreadCreateContext;
use LDLib\Discord\Context\VoiceStateUpdateContext;
use LDLib\Discord\Functionality\Functionalities;
use LDLib\Discord\Functionality\GuildSlashCommand;
use LDLib\Discord\Objects\ApplicationCommandInteractionData;
use LDLib\Discord\Objects\Interaction;
use LDLib\Discord\Objects\InteractionContextType;
use LDLib\Discord\Objects\MessageComponentInteractionData;
use LDLib\Discord\Objects\ModalSubmitInteractionData;
use LDLib\Logger\Logger;
use LDLib\Logger\LogLevel;
use Swoole\Coroutine;
use Swoole\WebSocket\Frame;

use function LDLib\Net\curl_quickRequest;
use function Swoole\Coroutine\go;

enum Intents:int {
    case GUILDS = 1;
    case GUILD_MEMBERS = 1 << 1;
    case GUILD_MODERATION = 1 << 2;
    case GUILD_EXPRESSIONS = 1 << 3;
    case GUILD_INTEGRATIONS = 1 << 4;
    case GUILD_WEBHOOKS = 1 << 5;
    case GUILD_INVITES = 1 << 6;
    case GUILD_VOICE_STATES = 1 << 7;
    case GUILD_PRESENCES = 1 << 8;
    case GUILD_MESSAGES = 1 << 9;
    case GUILD_MESSAGE_REACTIONS = 1 << 10;
    case GUILD_MESSAGE_TYPING = 1 << 11;
    case DIRECT_MESSAGES = 1 << 12;
    case DIRECT_MESSAGE_REACTIONS = 1 << 13;
    case DIRECT_MESSAGE_TYPING = 1 << 14;
    case MESSAGE_CONTENT = 1 << 15;
    case GUILD_SCHEDULED_EVENTS = 1 << 16;
    case AUTO_MODERATION_CONFIGURATION = 1 << 20;
    case AUTO_MODERATION_EXECUTION = 1 << 21;
    case GUILD_MESSAGE_POLLS = 1 << 24;
    case DIRECT_MESSAGE_POLLS = 1 << 25;
}

enum Permissions:int {
    case CREATE_INSTANT_INVITE = 1;
    case KICK_MEMBERS = 1 << 1;
    case BAN_MEMBERS = 1 << 2;
    case ADMINISTRATOR = 1 << 3;
    case MANAGE_CHANNELS = 1 << 4;
    case MANAGE_GUILD = 1 << 5;
    case ADD_REACTIONS = 1 << 6;
    case VIEW_AUDIT_LOG = 1 << 7;
    case PRIORITY_SPEAKER = 1 << 8;
    case STREAM = 1 << 9;
    case VIEW_CHANNEL = 1 << 10;
    case SEND_MESSAGES = 1 << 11;
    case SEND_TTS_MESSAGES = 1 << 12;
    case MANAGE_MESSAGES = 1 << 13;
    case EMBED_LINKS = 1 << 14;
    case ATTACH_FILES = 1 << 15;
    case READ_MESSAGE_HISTORY = 1 << 16;
    case MENTION_EVERYONE = 1 << 17;
    case USE_EXTERNAL_EMOJIS = 1 << 18;
    case VIEW_GUILD_INSIGHTS = 1 << 19;
    case CONNECT = 1 << 20;
    case SPEAK = 1 << 21;
    case MUTE_MEMBERS = 1 << 22;
    case DEAFEN_MEMBERS = 1 << 23;
    case MOVE_MEMBERS = 1 << 24;
    case USE_VAD = 1 << 25;
    case CHANGE_NICKNAME = 1 << 26;
    case MANAGE_NICKNAMES = 1 << 27;
    case MANAGE_ROLES = 1 << 28;
    case MANAGE_WEBHOOKS = 1 << 29;
    case MANAGE_GUILD_EXPRESSIONS = 1 << 30;
    case USE_APPLICATION_COMMANDS = 1 << 31;
    case REQUEST_TO_SPEAK = 1 << 32;
    case MANAGE_EVENTS = 1 << 33;
    case MANAGE_THREADS = 1 << 34;
    case CREATE_PUBLIC_THREADS = 1 << 35;
    case CREATE_PRIVATE_THREADS = 1 << 36;
    case USE_EXTERNAL_STICKERS = 1 << 37;
    case SEND_MESSAGES_IN_THREADS = 1 << 38;
    case USE_EMBEDDED_ACTIVITIES = 1 << 39;
    case MODERATE_MEMBERS = 1 << 40;
    case VIEW_CREATOR_MONETIZATION_ANALYTICS = 1 << 41;
    case USE_SOUNDBOARD = 1 << 42;
    case CREATE_GUILD_EXPRESSIONS = 1 << 43;
    case CREATE_EVENTS = 1 << 44;
    case USE_EXTERNAL_SOUNDS = 1 << 45;
    case SEND_VOICE_MESSAGES = 1 << 46;
    case SEND_POLLS = 1 << 49;
    case USE_EXTERNAL_APPS = 1 << 50;
}

enum IntegrationType:int {
    case GUILD_INSTALL = 0;
    case USER_INSTALL = 1;
}

enum InteractionType:int {
    case PING = 1;
    case APPLICATION_COMMAND = 2;
    case MESSAGE_COMPONENT = 3;
    case APPLICATION_COMMAND_AUTOCOMPLETE = 4;
    case MODAL_SUBMIT = 5;
}

enum InteractionCallbackType:Int {
    case PONG = 1;
    case CHANNEL_MESSAGE_WITH_SOURCE = 4;
    case DEFERRED_CHANNEL_MESSAGE_WITH_SOURCE = 5;
    case DEFERRED_UPDATE_MESSAGE = 6;
    case UPDATE_MESSAGE = 7;
    case APPLICATION_COMMAND_AUTOCOMPLETE_RESULT = 8;
    case MODAL = 9;
    case PREMIUM_REQUIRED = 10;
    case LAUNCH_ACTIVITY = 12;
}

enum ComponentType:Int {
    case ACTION_ROW = 1;
    case BUTTON = 2;
    case STRING_SELECT = 3;
    case TEXT_INPUT = 4;
    case USER_SELECT = 5;
    case ROLE_SELECT = 6;
    case MENTIONABLE_SELECT = 7;
    case CHANNEL_SELECT = 8;
    case SECTION = 9;
    case TEXT_DISPLAY = 10;
    case THUMBNAIL = 11;
    case MEDIA_GALLERY = 12;
    case FILE = 13;
    case SEPARATOR = 14;
    case CONTAINER = 17;
    case LABEL = 18;
    case FILE_UPLOAD = 19;
    case RADIO_GROUP = 21;
    case CHECKBOX_GROUP = 22;
    case CHECKBOX = 23;
}

enum ActionRowChildComponent:Int {
    case BUTTON = 2;
    case STRING_SELECT = 3;
    case USER_SELECT = 5;
    case ROLE_SELECT = 6;
    case MENTIONABLE_SELECT = 7;
    case CHANNEL_SELECT = 8;
}

enum ContainerChildComponent:Int {
    case ACTION_ROW = 1;
    case SECTION = 9;
    case TEXT_DISPLAY = 10;
    case MEDIA_GALLERY = 12;
    case SEPARATOR = 14;
    case FILE = 13;
}

enum LabelChildComponent:Int {
    case TEXT_INPUT = 4;
    case STRING_SELECT = 3;
    case USER_SELECT = 5;
    case ROLE_SELECT = 6;
    case MENTIONABLE_SELECT = 7;
    case CHANNEL_SELECT = 8;
}

enum TextInputStyle:Int {
    case SHORT = 1;
    case PARAGRAPH = 2;
}

enum ButtonComponentStyle:Int {
    case PRIMARY = 1;
    case SECONDARY = 2;
    case SUCCESS = 3;
    case DANGER = 4;
    case LINK = 5;
    case PREMIUM = 6;
}

enum ApplicationCommandType:int {
    case CHAT_INPUT = 1;
    case USER = 2;
    case MESSAGE = 3;
    case PRIMARY_ENTRY_POINT = 4;
}

enum ApplicationCommandOptionType:Int {
    case SUB_COMMAND = 1;
    case SUB_COMMAND_GROUP = 2;
    case STRING = 3;
    case INTEGER = 4;
    case BOOLEAN = 5;
    case USER = 6;
    case CHANNEL = 7;
    case ROLE = 8;
    case MENTIONABLE = 9;
    case NUMBER = 10;
    case ATTACHMENT = 11;
}

enum MessageFlags:Int {
    case CROSSPOSTED = 1;
    case IS_CROSSPOST = 1 << 1;
    case SUPPRESS_EMBEDS = 1 << 2;
    case SOURCE_MESSAGE_DELETED = 1 << 3;
    case URGENT = 1 << 4;
    case HAS_THREAD = 1 << 5;
    case EPHEMERAL = 1 << 6;
    case LOADING = 1 << 7;
    case FAILED_TO_MENTION_SOME_ROLES_IN_THREAD = 1 << 8;
    case SUPPRESS_NOTIFICATIONS = 1 << 12;
    case IS_VOICE_MESSAGE = 1 << 13;
    case HAS_SNAPSHOT = 1 << 14;
    case IS_COMPONENTS_V2 = 1 << 15;
}

enum MessageReferenceType:int {
    case DEFAULT = 0;
    case FORWARD = 1;
}

enum ChannelType:int {
    case GUILD_TEXT = 0;
    case DM = 1;
    case GUILD_VOICE = 2;
    case GROUP_DM = 3;
    case GUILD_CATEGORY = 4;
    case GUILD_ANNOUNCEMENT = 5;
    case ANNOUNCEMENT_THREAD = 10;
    case PUBLIC_THREAD = 11;
    case PRIVATE_THREAD = 12;
    case GUILD_STAGE_VOICE = 13;
    case GUILD_DIRECTORY = 14;
    case GUILD_FORUM = 15;
    case GUILD_MEDIA = 16;
}

class Discord {
    public string $botId;

    public ?string $wssURL = null;
    public ?string $connectURL = null;
    public WSClient $wsClient;

    public bool $isIdentified = false;
    public ?string $resumeGatewayURL = null;
    public ?string $sessionID = null;
    public ?int $lastSequenceNumber = null;

    public array $queued = [];

    public ConnectionPool $pdoConnectionPool;
    public ConnectionPool $valkeyConnectionPool;

    public \Closure $onThreadCreate;
    public \Closure $onMessageCreate;
    public \Closure $onMessageUpdate;
    public \Closure $onMessageReactionAdd;
    public \Closure $onMessageReactionRemove;
    public \Closure $onInteractionCreate;
    public \Closure $onVoiceStateUpdate;
    public \Closure $onGuildMemberAdd;
    public \Closure $onGuildMemberRemove;
    public \Closure $onGuildMemberUpdate;

    public Functionalities $functionalities;
    public bool $automaticallyProcessEvents = true;

    public function __construct(
        public string $botToken,
        public LDValkey $valkey,
        public int $intents=0,
        public string $apiUrl="https://discord.com/api/v10",
        public string $connectUrlPath ="/?v=10&encoding=json",
        public array $pdoPoolCapacities=[10,30,50],
        public array $valkeyPoolCapacities=[10,30,50]
    ) {
        $this->botId = $_SERVER['BOT_ID'];
        $this->wssURL = $this->connectURL = $valkey->get('wssURL');
        $this->resumeGatewayURL = $valkey->get('resumeGatewayURL');
        $this->sessionID = $valkey->get('sessionID');
        $this->lastSequenceNumber = $valkey->get('lastSequenceNumber');
        $f = function(Frame $frame, string $eventName) {
            if (!$this->automaticallyProcessEvents) return;
            $this->processGatewayEvent($frame,$eventName);
        };
        $this->onThreadCreate = $f;
        $this->onMessageCreate = $f;
        $this->onMessageUpdate = $f;
        $this->onMessageReactionAdd = $f;
        $this->onMessageReactionRemove = $f;
        $this->onInteractionCreate = $f;
        $this->onVoiceStateUpdate = $f;
        $this->onGuildMemberAdd = $f;
        $this->onGuildMemberRemove = $f;
        $this->onGuildMemberUpdate = $f;

        $this->functionalities = new Functionalities();

        if ($this->wssURL == null) {
            $v = curl_quickRequest("$apiUrl/gateway/bot",[
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
            ],10)['res']??null;
            if ($v == null) throw new \Exception("Couldn't connect to gateway.");
            $json = json_decode($v,true);

            $this->wssURL = $this->connectURL = $json['url'];
            $valkey->set('wssURL',$json['url'],['EX' => 3600*24*3]);
        }
        if (isset($this->resumeGatewayURL)) {
            $this->connectURL = $this->resumeGatewayURL;
        }

        $this->pdoConnectionPool = new ConnectionPool(fn() => new LDPDO(),$this->pdoPoolCapacities,null,'PDOPool');
        $this->valkeyConnectionPool = new ConnectionPool(fn() => new LDValkey(),$this->valkeyPoolCapacities,null,'ValkeyPool');
    }

    public function updateCommands():bool {

        $res = $this->api_getCurrentUserGuilds();
        if ($res['httpCode'] !== 200) {
            Logger::log(LogLevel::ERROR, 'DISCORD', "Couldn't overwrite commands: {$res['res']}");
            return false;
        }

        $commands = $this->functionalities->getGlobalCommandsArray();
        $this->api_overwriteGlobalApplicationCommands($commands);
        if ($res['httpCode'] !== 200) {
            Logger::log(LogLevel::ERROR, 'DISCORD', "Couldn't overwrite commands: {$res['res']}");
            return false;
        }

        $commands = $this->functionalities->getGuildCommandsArray();
        $guilds = json_decode($res['res'],true);
        foreach ($guilds as $guild) {
            $res = $this->api_overwriteGuildApplicationCommands($guild['id'],$commands);
            if ($res['httpCode'] !== 200) {
                Logger::log(LogLevel::ERROR, 'DISCORD', "Couldn't overwrite commands: {$res['res']}");
                return false;
            }
        }

        return true;
    }

    public function connect() { // returning TRUE means reconnect instead of ending the script
        $host = preg_replace('/^wss:\/\//','',$this->connectURL,1);
        $this->wsClient = new WSClient(new \Swoole\Coroutine\Http\Client($host,443,true));
        $res = $this->wsClient->connect("{$this->connectUrlPath}",false);
        if ($res !== true) return $res;

        $nextHeartbeat = null;
        $heartbeatInterval = null;
        $heartbeatReceptionMaxTime = null;
        $connectFinalizationMaxTime = null;

        // return 2 to loop immediately
        // return 1 to continue normally
        // return 0 to do reconnection
        // return -1 to end connection
        $processData = function($frame,$msTime) use(&$processData,&$nextHeartbeat,&$heartbeatInterval,&$heartbeatReceptionMaxTime,&$connectFinalizationMaxTime):int {
            $discordV = json_decode($frame->data,true);

            switch ($discordV['op']??null) {
                case 0: // Dispatch
                    $this->isIdentified = true;
                    $d = $discordV['d']??null;
                    $t = $discordV['t']??null;
                    $s = $discordV['s']??null;
                    if ($s !== null) {
                        if ($this->lastSequenceNumber == null) $this->lastSequenceNumber = $s;
                        else {
                            if ($s <= $this->lastSequenceNumber) break;
                            else if ($s === $this->lastSequenceNumber+1) $this->lastSequenceNumber = $s;
                            else {
                                Logger::log(LogLevel::WARN,'DISCORD',"Received an event to queue. (curr seq: {$this->lastSequenceNumber} · event seq: $s)");
                                $this->queued[$s] = $discordV; break;
                            }
                        }
                        $this->valkey->set('lastSequenceNumber',$this->lastSequenceNumber,['EX' => 3600]);
                    }

                    if (isset($d['resume_gateway_url'],$d['session_id'])) {
                        $this->resumeGatewayURL = $d['resume_gateway_url'];
                        $this->sessionID = $d['session_id'];
                        $this->valkey->set('resumeGatewayURL',$this->resumeGatewayURL,['EX' => 3600*24]);
                        $this->valkey->set('sessionID',$this->sessionID,['EX' => 3600*24]);
                    }

                    switch ($t) {
                        case 'READY': $connectFinalizationMaxTime = null; break;
                        case 'RESUMED': $connectFinalizationMaxTime = null; break;
                        case 'MESSAGE_CREATE': go(function() use ($frame,$t) { $this->onMessageCreate->call($this,$frame,$t); }); break;
                        case 'MESSAGE_UPDATE': go(function() use ($frame,$t) { $this->onMessageUpdate->call($this,$frame,$t); }); break;
                        case 'MESSAGE_REACTION_ADD': go(function() use ($frame,$t) { $this->onMessageReactionAdd->call($this,$frame,$t); }); break;
                        case 'MESSAGE_REACTION_REMOVE': go(function() use ($frame,$t) { $this->onMessageReactionRemove->call($this,$frame,$t); }); break;
                        case 'INTERACTION_CREATE': go(function() use ($frame,$t) { $this->onInteractionCreate->call($this,$frame,$t); }); break;
                        case 'GUILD_MEMBER_ADD': go(function() use ($frame,$t) { $this->onGuildMemberAdd->call($this,$frame,$t); }); break;
                        case 'GUILD_MEMBER_REMOVE': go(function() use ($frame,$t) { $this->onGuildMemberRemove->call($this,$frame,$t); }); break;
                        case 'GUILD_MEMBER_UPDATE': go(function() use ($frame,$t) { $this->onGuildMemberUpdate->call($this,$frame,$t); }); break;
                        case 'THREAD_CREATE': go(function() use ($frame,$t) { $this->onThreadCreate->call($this,$frame,$t); }); break;
                        case 'VOICE_STATE_UPDATE': go(function() use ($frame,$t) { $this->onVoiceStateUpdate->call($this,$frame,$t); }); break;
                        case 'GUILD_CREATE': case 'GUILD_UPDATE': case 'GUILD_DELETE': case 'GUILD_ROLE_CREATE':
                        case 'GUILD_ROLE_UPDATE': case 'GUILD_ROLE_DELETE': case 'CHANNEL_CREATE': case 'CHANNEL_UPDATE':
                        case 'CHANNEL_DELETE': case 'CHANNEL_PINS_UPDATE': case 'THREAD_UPDATE':
                        case 'THREAD_DELETE': case 'THREAD_LIST_SYNC': case 'THREAD_MEMBER_UPDATE': case 'THREAD_MEMBERS_UPDATE':
                        case 'STAGE_INSTANCE_CREATE': case 'STAGE_INSTANCE_UPDATE': case 'STAGE_INSTANCE_DELETE':
                        case 'VOICE_CHANNEL_STATUS_UPDATE': case 'VOICE_CHANNEL_START_TIME_UPDATE':
                            break;
                        default: Logger::log(LogLevel::WARN, 'DISCORD', "Unknown gateway event: $t"); break;
                    }

                    if (isset($this->queued[$s+1])) {
                        $nextS = $s+1;
                        Logger::log(LogLevel::WARN,'DISCORD',"Processing event in queue. (curr seq: {$this->lastSequenceNumber} · event seq: {$nextS})");
                        $newFrame = $this->queued[$nextS];
                        unset($this->queued[$nextS]);
                        $msTime = round(microtime(true) * 1000);
                        $processData($newFrame,$msTime);
                    }

                    break;
                case 1: // Heartbeat
                    $nextHeartbeat = $msTime;
                    return 2;
                case 7: // Reconnect
                    $this->isIdentified = false;
                    $this->wsClient->client->close();
                    return 0;
                case 9: // Invalid Session
                    $d = $discordV['d'];
                    if ($d === true) $this->resume();
                    else {
                        $this->valkey->del(['resumeGatewayURL','sessionID']);
                        $this->resumeGatewayURL = $this->sessionID = null;
                        $this->isIdentified = false;
                        $this->wsClient->client->close();
                        return 0;
                    }
                    break;
                case 10: // Hello
                    $d = $discordV['d'];
                    $heartbeatInterval = $d['heartbeat_interval'];
                    $nextHeartbeat = $msTime + ($_SERVER['LD_LOCAL'] === '1' ? 0 : $heartbeatInterval * random_int(0,1));
                    $heartbeatReceptionMaxTime = $nextHeartbeat + 10000;
                    break;
                case 11: // Heartbeat ACK
                    $heartbeatReceptionMaxTime = null;
                    if (!$this->isIdentified) {
                        if (isset($this->resumeGatewayURL,$this->sessionID)) $this->resume();
                        else $this->identify();
                        $connectFinalizationMaxTime = $msTime + 10000;
                    }
                    break;
                default: Logger::log(LogLevel::ERROR,'DISCORD',"Unknown op code: {$discordV['op']}."); break;
            }

            return 1;
        };

        while (true) {
            $msTime = round(microtime(true) * 1000);
            if ($heartbeatReceptionMaxTime != null && $msTime >= $heartbeatReceptionMaxTime) {
                Logger::log(LogLevel::WARN, 'DISCORD', "Hearbeat wasn't received in time.");
                $this->isIdentified = false;
                $this->wsClient->client->close();
                return true;
            }
            if ($connectFinalizationMaxTime != null && $msTime >= $connectFinalizationMaxTime) {
                Logger::log(LogLevel::WARN, 'DISCORD', "Identify or Resume didn't receive a successful response in time.");
                $this->isIdentified = false;
                $this->wsClient->client->close();
                return true;
            }
            if ($nextHeartbeat != null && $msTime >= $nextHeartbeat) {
                $nextHeartbeat += $heartbeatInterval;
                $heartbeatReceptionMaxTime = $msTime + 10000;
                $d = $this->lastSequenceNumber??'null';
                Logger::log(LogLevel::TRACE, 'DISCORD', "Send heartbeat: {\"op\":1, \"d\":$d}");
                $this->wsClient->client->push("{\"op\":1, \"d\":$d}");
            }

            $frame = $this->wsClient->client->recv();
            if ($frame == null) { Coroutine::sleep(0.1); continue; }
            if ($frame->opcode === 8) {
                Logger::log(LogLevel::WARN, 'DISCORD', "Connection closed. (code: $frame?->code · reason: $frame?->reason)");
                // Reconnect in 5 seconds if Discord asks the connection to close for some reason
                Coroutine::sleep(5);
                return true;
            }

            switch ($processData($frame,$msTime)) {
                case 2: continue 2;
                case 1: break;
                case 0: return true;
                case -1: return false;
                default: break;
            }

            Coroutine::sleep(0.1);
        }
    }

    public function processGatewayEvent(Frame $frame, string $eventName) {
        $pdo = $this->pdoConnectionPool->get();
        $valkey = $this->valkeyConnectionPool->get();
        switch ($eventName) {
            case 'MESSAGE_CREATE':
                $context = new MessageCreateContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onMessageCreate as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'MESSAGE_UPDATE':
                $context = new MessageUpdateContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onMessageUpdate as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'MESSAGE_REACTION_ADD':
                $context = new MessageReactionAddContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onMessageReactionAdd as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'MESSAGE_REACTION_REMOVE':
                $context = new MessageReactionRemoveContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onMessageReactionRemove as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'INTERACTION_CREATE':
                $interaction = json_decode($frame->data,true)['d'];
                $i = Interaction::fromArray($interaction);
                switch ($i->type) {
                    case InteractionType::APPLICATION_COMMAND:
                        assert($i->data instanceof ApplicationCommandInteractionData);

                        $f = match ($i->data->type) {
                            ApplicationCommandType::CHAT_INPUT->value => $this->functionalities->getGuildSlashCommand($i->data->name)?->getResolver($i->data->getFullName())
                                ?? $this->functionalities->getGlobalSlashCommand($i->data->name)?->getResolver($i->data->getFullName()),
                            ApplicationCommandType::USER->value => $this->functionalities->getGuildUserCommand($i->data->name)?->resolver,
                            default => null
                        };
                        if ($f == null) break;

                        $f(new SlashCommandContext($this,$frame,$pdo),$i->data,$pdo,$valkey);
                        if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                        break;
                    case InteractionType::APPLICATION_COMMAND_AUTOCOMPLETE:
                        assert($i->data instanceof ApplicationCommandInteractionData);
                        $f = $this->functionalities->getAutocompleteResponse($i->data->name)?->resolver;
                        if ($f == null) break;
                        $f(new AutocompleteResponseContext($this,$frame,$pdo),$i->data,$pdo,$valkey);
                        if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                        break;
                    case InteractionType::MESSAGE_COMPONENT:
                        assert($i->data instanceof MessageComponentInteractionData);
                        $f = $this->functionalities->getMsgComponentResponse($i->data->myCustomId)?->resolver;
                        if ($f == null) break;
                        $f(new MsgComponentResponseContext($this,$frame,$pdo),$i->data,$pdo,$valkey);
                        if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                        break;
                    case InteractionType::MODAL_SUBMIT:
                        assert($i->data instanceof ModalSubmitInteractionData);
                        $f = $this->functionalities->getModalResponse($i->data->myCustomId)?->resolver;
                        if ($f == null) break;
                        $f(new ModalResponseContext($this,$frame,$pdo),$i->data,$pdo,$valkey);
                        if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                        break;
                }
                break;
            case 'GUILD_MEMBER_ADD':
                $context = new GuildMemberAddContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onGuildMemberAdd as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'GUILD_MEMBER_REMOVE':
                $context = new GuildMemberRemoveContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onGuildMemberRemove as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'GUILD_MEMBER_UPDATE':
                $context = new GuildMemberUpdateContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onGuildMemberUpdate as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'THREAD_CREATE':
                $context = new ThreadCreateContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onThreadCreate as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            case 'VOICE_STATE_UPDATE':
                $context = new VoiceStateUpdateContext($this,$frame,$pdo);
                foreach ($this->functionalities->receivers_onVoiceStateUpdate as $f) {
                    $f($context,$pdo,$valkey);
                    if ($pdo->isInTransaction()) { throw new \Exception("Transaction not closed."); }
                } break;
            default: break;
        }
        $this->pdoConnectionPool->put($pdo);
        $this->valkeyConnectionPool->put($valkey);
    }

    public function registerRole(LDPDO $pdo, string $serverId, ?string $name="new role", string $permissions='0', array $colors=['primary_color'=>0], bool $hoist=false, ?string $icon=null, ?string $unicodeEmoji=null, bool $mentionable=false) {
        $stmt = $pdo->prepare('SELECT * FROM server_roles WHERE server_id=? AND name=?');
        $stmt->execute([$serverId,$name]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $res = $this->api_getGuildRole($serverId,$row['id']);
            if ($res['httpCode'] !== 200) { Logger::log(LogLevel::WARN,'DISCORD',"registerRole: '$name' not found. (server_id: $serverId)"); $row = false; }
            else {
                $role = json_decode($res['res'],true);
                if ($role['name'] !== $row['name']) {
                    $this->api_modifyGuildRole($serverId,$row['id'],$row['name']);
                }
            }
        }
        if ($row === false) {
            $res = $this->api_createGuildRole($serverId,$name,$permissions,$colors,$hoist,$icon,$unicodeEmoji,$mentionable);
            if ($res['httpCode'] !== 200) { Logger::log(LogLevel::ERROR,'DISCORD',"registerRole: '$name' failure. (server_id: $serverId)"); return null; }
            $role = json_decode($res['res'],true);
            $stmt = $pdo->prepare('INSERT INTO server_roles(server_id,name,id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=VALUE(id) RETURNING *');
            $stmt->execute([$serverId,$name,$role['id']]);
            $row = $stmt->fetch();
        }
        return $row;
    }

    public function getRegisteredRole(LDPDO $pdo, string $serverId, string $name) {
        $stmt = $pdo->prepare('SELECT * FROM server_roles WHERE server_id=? AND name=? LIMIT 1');
        $stmt->execute([$serverId,$name]);
        return $stmt->fetch();
    }

    private function identify(?int $intents=null) {
        $intents ??= $this->intents;
        $this->lastSequenceNumber = null;
        Logger::log(LogLevel::INFO,'DISCORD',"Send IDENTIFY event. (intents: $intents)");
        return $this->wsClient->client->push(json_encode([
            'op' => 2,
            'd' => [
                'token' => $this->botToken??'null',
                'intents' => $intents,
                'properties' => [
                    'os' => 'linux',
                    'browser' => 'ldlib',
                    'device' => 'ldlib'
                ]
            ]
        ]));
    }

    private function resume() {
        Logger::log(LogLevel::INFO,'DISCORD',"Send RESUME event. (sessionId: {$this->sessionID} · seq: {$this->lastSequenceNumber})");
        return $this->wsClient->client->push(json_encode([
            'op' => 6,
            'd' => [
                'token' => $this->botToken??'null',
                'session_id' => $this->sessionID??'null',
                'seq' => $this->lastSequenceNumber??'null'
            ]
        ]));
    }

    public function api_getCurrentUserGuilds(int $limit=200, ?string $after=null, ?string $before=null, bool $withCounts=false, int $retryXTimes=1) {
        $url = "{$this->apiUrl}/users/@me/guilds?limit=$limit";
        if ($after !== null) $url .= "&after=$after";
        if ($before !== null) $url .= "&before=$before";
        if ($withCounts === true) $url .= "&withCounts=true";
        do $res = curl_quickRequest($url,[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_getCurrentUserGuilds : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_createDM(string $recipientId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/users/@me/channels",[
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode([
                'recipient_id' => $recipientId
            ], JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_createDM : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_getChannelMessage(string $channelId, string $messageId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/channels/{$channelId}/messages/$messageId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_getChannelMessage : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_createMessage(string $channelId, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/channels/{$channelId}/messages",[
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_createMessage : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_editMessage(string $channelId, string $messageId, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/channels/{$channelId}/messages/$messageId",[
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_editMessage : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_deleteMessage(string $channelId, string $messageId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/channels/{$channelId}/messages/$messageId",[
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"],
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_deleteMessage : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }


    public function api_getGuild(string $serverId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/{$serverId}",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_getGuild : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_getGuildEmoji(string $serverId, string $emojiId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/{$serverId}/emojis/$emojiId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "api_getGuildEmoji : unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_getGuildMember(string $serverId, string $userId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/members/$userId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "getGuildMember '$serverId'-'$userId': unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_listGuildMembers(string $serverId, int $limit=1, ?string $after=null, int $retryXTimes=1) {
        $url = "{$this->apiUrl}/guilds/$serverId/members?limit=$limit";
        if ($after !== null) $url .= "&after=$after";
        do $res = curl_quickRequest($url,[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "listGuildMembers '$serverId': unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_modifyGuildMember(string $serverId, string $userId, ?string $nick=null, ?array $roles=null, ?bool $mute=null, ?bool $deaf=null, ?string $channelId=null, ?string $communicationDisabledUntil=null, ?int $flags=null, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/members/$userId",[
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode([
                'nick' => $nick,
                'roles' => $roles,
                'mute' => $mute,
                'deaf' => $deaf,
                'channel_id' => $channelId,
                'communication_disabled_until' => $communicationDisabledUntil,
                'flags' => $flags
            ], JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "modifyGuildMember '$serverId'-'$userId': unexpected httpCode {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_addGuildMemberRole(string $serverId, string $userId, string $roleId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/members/$userId/roles/$roleId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 204) Logger::log(LogLevel::ERROR, 'DISCORD', "addGuildMemberRole '$userId'-'$roleId': unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_removeGuildMemberRole(string $serverId, string $userId, string $roleId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/members/$userId/roles/$roleId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 204) Logger::log(LogLevel::ERROR, 'DISCORD', "addGuildMemberRole '$userId'-'$roleId': unexpected http code {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_getGuildRole(string $serverId, string $roleId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/roles/$roleId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200 && $res['httpCode'] !== 429) Logger::log(LogLevel::ERROR, 'DISCORD', "getGuildRole '$roleId' error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_createGuildRole(string $serverId, ?string $name="new role", string $permissions='0', array $colors=['primary_color'=>0], bool $hoist=false, ?string $icon=null, ?string $unicodeEmoji=null, bool $mentionable=false, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/roles",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode([
                'name' => $name,
                'permissions' => $permissions,
                'colors' => $colors,
                'hoist' => $hoist,
                'icon' => $icon,
                'unicode_emoji' => $unicodeEmoji,
                'mentionable' => $mentionable
            ], JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "createGuildRole error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_modifyGuildRolePositions(string $serverId, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/roles",[
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "modifyGuildRolePositions '$serverId': unexpected httpCode {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_modifyGuildRole(string $serverId, string $roleId, ?string $name=null, string $permissions='0', array $colors=['primary_color'=>0], ?bool $hoist=null, ?string $icon=null, ?string $unicodeEmoji=null, ?bool $mentionable=null, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/roles/$roleId",[
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode([
                'name' => $name,
                'permissions' => $permissions,
                'colors' => $colors,
                'hoist' => $hoist,
                'icon' => $icon,
                'unicode_emoji' => $unicodeEmoji,
                'mentionable' => $mentionable
            ], JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "modifyGuildRole '$serverId'-'$roleId': unexpected httpCode {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_deleteGuildRole(string $serverId, string $roleId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/guilds/$serverId/roles/$roleId",[
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 204) Logger::log(LogLevel::ERROR, 'DISCORD', "deleteGuildRole '$serverId': unexpected httpCode {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_overwriteGlobalApplicationCommands(array $commands, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/applications/{$this->botId}/commands",[
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($commands, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "overwriteGuildApplicationCommands error {$res['httpCode']}: {$res['res']}");
        return $res;
    }
    public function api_overwriteGuildApplicationCommands(string $serverId, array $commands, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/applications/{$this->botId}/guilds/$serverId/commands",[
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($commands, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "overwriteGuildApplicationCommands error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_createInteractionResponse(string $interactionId, string $interactionToken, InteractionCallbackType $type, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/interactions/$interactionId/$interactionToken/callback?with_response=true",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode([
                'type' => $type,
                'data' => $data
            ], JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "createInteractionResponse error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_editOriginalInteractionResponse(string $interactionToken, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/webhooks/{$this->botId}/$interactionToken/messages/@original",[
            CURLOPT_CUSTOMREQUEST => "PATCH",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "editOriginalInteractionResponse error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_createFollowupMessage(string $interactionToken, array $data, $wait=false, $withComponents=false, int $retryXTimes=1) {
        $bWait = $wait ? 'true' : 'false';
        $bComponents = $withComponents ? 'true' : 'false';
        do $res = curl_quickRequest("{$this->apiUrl}/webhooks/{$this->botId}/$interactionToken?wait=$bWait&with_components=$bComponents",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "createFollowupMessage error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_getFollowupMessage(string $interactionToken, string $messageId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/webhooks/{$this->botId}/$interactionToken/messages/$messageId",[
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"]
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200 && $res['httpCode'] !== 429) Logger::log(LogLevel::ERROR, 'DISCORD', "getFollowupMessage '$messageId' error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_editFollowupMessage(string $interactionToken, string $messageId, array $data, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/webhooks/{$this->botId}/$interactionToken/messages/$messageId",[
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bot {$this->botToken}"],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR)
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 200) Logger::log(LogLevel::ERROR, 'DISCORD', "editFollowupMessage '$messageId' error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public function api_deleteFollowupMessage(string $interactionToken, string $messageId, int $retryXTimes=1) {
        do $res = curl_quickRequest("{$this->apiUrl}/webhooks/{$this->botId}/$interactionToken/messages/$messageId",[
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bot {$this->botToken}"],
        ],10); while (@$res['httpCode'] === 429 && $retryXTimes-- > 0 && @usleep(floatval(json_decode($res['res'],true)['retry_after'])*10000000) == null);
        if ($res['httpCode'] !== 204) Logger::log(LogLevel::ERROR, 'DISCORD', "deleteFollowupMessage '$messageId' error {$res['httpCode']}: {$res['res']}");
        return $res;
    }

    public static function msgEscapeCharacters(string $s) {
        return str_replace(['*','/','#','\\','_'],['\*','\/','\#','\\\\','\_'],$s);
    }
}

enum JsonErrorCodes:int {
    case UNKNOWN_ROLE = 10011;
}
?>