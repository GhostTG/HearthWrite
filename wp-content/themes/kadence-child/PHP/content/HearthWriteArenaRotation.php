<?php
/**
 * Weekly Prompt auto-rotation — catalog + ensure-active when the schedule queue is empty.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tre-locked Weekly Prompt texts used when the site auto-starts the next week.
 *
 * Each auto-start creates a **new** prompt post (same title is fine) so prior
 * weeks’ submissions and votes stay attached to their original prompt_id.
 *
 * @return list<array{title:string,content:string,excerpt:string,theme:string}>
 */
function hw_arena_rotation_catalog() {
    $catalog = [
        [
            'title'   => 'The Last Message',
            'content' => "You receive a message from someone you haven't heard from in years.\n\nThe message contains only three words:\n\n\"Don't come home.\"\n\nWrite what happens next.",
            'excerpt' => "You receive a message from someone you haven't heard from in years. The message contains only three words: \"Don't come home.\"",
            'theme'   => 'Mystery / suspense',
        ],
        [
            'title'   => 'The Thing They Left Behind',
            'content' => "Someone you know has disappeared.\n\nThey left behind one object that makes no sense.\n\nWhy did they leave it, and what does it mean?",
            'excerpt' => 'Someone you know has disappeared. They left behind one object that makes no sense.',
            'theme'   => 'Mystery',
        ],
        [
            'title'   => 'An Ordinary Day',
            'content' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
            'excerpt' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
            'theme'   => 'Character study',
        ],
        [
            'title'   => 'The Cartographer’s Error',
            'content' => "Every map of the kingdom shows a calm bay south of the cliffs.\n\nWhen your ship reaches those coordinates at dusk, a lantern-lit city rises from the fog—and the harbormaster already knows your name.",
            'excerpt' => 'Every map shows an empty bay, yet at dusk a lantern-lit city rises from the fog and the harbormaster already knows your name.',
            'theme'   => 'Fantasy',
        ],
        [
            'title'   => 'Closing Time at the Night Market',
            'content' => "Once a year, a market opens between midnight and first light where merchants trade only in memories, promises, and unasked questions.\n\nYour character arrives with one minute left before the stalls vanish.",
            'excerpt' => 'A midnight market trades in memories and promises, and your character arrives with one minute left before it vanishes.',
            'theme'   => 'Urban fantasy',
        ],
        [
            'title'   => 'The Borrowed Coat',
            'content' => "In a downpour, a stranger lends you a heavy wool coat and disappears into the crowd.\n\nWhen you reach into the lining at home, you find a brass key, a train ticket dated tomorrow, and a handwritten warning.",
            'excerpt' => 'A stranger lends you a coat in the rain; tucked in the lining are a brass key, tomorrow’s train ticket, and a warning.',
            'theme'   => 'Thriller',
        ],
        [
            'title'   => 'First Signal from the Silent Moon',
            'content' => "For forty years, the listening array pointed at the outer moon recorded only static.\n\nTonight, it repeats a lullaby your grandmother used to hum.",
            'excerpt' => 'After forty years of static from an outer moon, the listening array plays a lullaby your grandmother used to hum.',
            'theme'   => 'Sci-Fi',
        ],
        [
            'title'   => 'The Apprentice’s Bargain',
            'content' => "Your master retires at sundown and leaves you the workshop, the debts, and one locked ledger.\n\nThe first customer through the door isn't human—and claims your master owes them a favor.",
            'excerpt' => 'You inherit your master’s workshop at sundown; your first customer isn’t human and has come to collect a debt.',
            'theme'   => 'Cozy fantasy',
        ],
        [
            'title'   => 'Two Seats by the Window',
            'content' => "Two rivals who swore never to speak again end up snowed in at a mountain rail station.\n\nThere is one pot of tea, one candle, and six hours until the plow arrives.",
            'excerpt' => 'Two estranged rivals are snowed in at a mountain rail station with one pot of tea and six hours to wait.',
            'theme'   => 'Romance / drama',
        ],
        [
            'title'   => 'The Unwritten Law',
            'content' => "In your town, everyone obeys a rule nobody remembers inventing.\n\nToday, a newcomer breaks it in broad daylight—and the sky changes color.",
            'excerpt' => 'Everyone in town obeys an ancient rule no one remembers inventing, until a newcomer breaks it in broad daylight.',
            'theme'   => 'Speculative',
        ],
        [
            'title'   => 'Level Zero',
            'content' => "Everyone in the guild awakens with a Combat, Craft, or Arcane class at eighteen.\n\nYour appraisal crystal cracks and displays a title no archivist has ever recorded.",
            'excerpt' => 'Your awakening crystal cracks and displays a class title no archivist has ever seen.',
            'theme'   => 'Progression / LitRPG',
        ],
        [
            'title'   => 'The Lighthouse Keeper’s Ledger',
            'content' => "You take a summer posting at an automated coastal lighthouse.\n\nThe previous keeper’s logbook is spotless—except for the pages recording ships that sank a hundred years ago.",
            'excerpt' => 'The coastal lighthouse logbook records ships passing safely in the night—all of them sunk a century ago.',
            'theme'   => 'Gothic / horror',
        ],
        [
            'title'   => 'Recipe for a Forgotten Feast',
            'content' => "An old bakery oven refuses to cool down, and every loaf baked inside tastes like a day someone longs to relive.\n\nWrite about the customer who asks for a flavor that shouldn't exist.",
            'excerpt' => 'An enchanted bakery oven bakes loaves that taste like days people long to relive—until someone orders the impossible.',
            'theme'   => 'Slice of life',
        ],
        [
            'title'   => 'The Second Crown',
            'content' => "The royal coronation is set for noon, and you are the royal jeweler.\n\nAt eleven-thirty, you discover the crown in the vault is a brilliant forgery—and the thief left a note asking for your help.",
            'excerpt' => 'Half an hour before the coronation, the royal jeweler finds a forgery in the vault and a thief’s plea for help.',
            'theme'   => 'Political intrigue',
        ],
        [
            'title'   => 'Letters to the Dead Letter Office',
            'content' => "You sort undeliverable mail in a dusty basement bureau.\n\nEvery Tuesday for a year, an envelope arrives addressed to a person who has not been born yet—and today one is addressed to you.",
            'excerpt' => 'Every Tuesday, the Dead Letter Office receives mail addressed to the unborn—until one arrives with your name on it.',
            'theme'   => 'Epistolary',
        ],
        [
            'title'   => 'The Clockwork Orchard',
            'content' => "Deep beneath the dry valley, an ancient brass garden still blooms on schedule.\n\nSomeone has been pruning it every autumn, and you finally catch them at work.",
            'excerpt' => 'Beneath a dry valley, an ancient clockwork orchard still blooms—and tonight you catch whoever has been tending it.',
            'theme'   => 'Steampunk / fantasy',
        ],
        [
            'title'   => 'What the River Returned',
            'content' => "After the worst drought in living memory, the river bed dries to cracked stone.\n\nHalf-buried in the silt is something your village swore had been destroyed two generations ago.",
            'excerpt' => 'A historic drought exposes the riverbed, revealing something your village swore was destroyed two generations ago.',
            'theme'   => 'Historical / mystery',
        ],
        [
            'title'   => 'Passenger Number Seven',
            'content' => "Your sleeper shuttle carries six colonists in cryostasis across the dark.\n\nThe life-support monitor insists seven people are breathing—and the extra heartbeat is walking toward the bridge.",
            'excerpt' => 'A six-person sleeper shuttle registers seven breathing passengers, and the seventh heartbeat is walking toward the bridge.',
            'theme'   => 'Sci-Fi thriller',
        ],
        [
            'title'   => 'The Dragon’s Tax Collector',
            'content' => "Dragons do not burn cities anymore; they own the mortgages.\n\nYou are the junior auditor sent up the mountain to explain a discrepancy in the hoard.",
            'excerpt' => 'Dragons own the kingdom’s mortgages now, and you are the junior auditor sent up the mountain to audit the hoard.',
            'theme'   => 'Humor / fantasy',
        ],
        [
            'title'   => 'Rain on Tin Roofs',
            'content' => "Write a scene set entirely during a summer thunderstorm where two characters finally say the truth they have been circling for years.",
            'excerpt' => 'During a summer thunderstorm, two characters finally say the truth they have been circling for years.',
            'theme'   => 'Literary',
        ],
        [
            'title'   => 'The Glass Bridge',
            'content' => "A bridge of clear ice forms across the gorge for only three hours each winter solstice.\n\nCrossing it costs one secret; crossing back costs something far heavier.",
            'excerpt' => 'A bridge of clear ice appears for three hours each solstice; crossing costs a secret, and returning costs more.',
            'theme'   => 'Mythic fantasy',
        ],
        [
            'title'   => 'The Understudy’s Curtain Call',
            'content' => "The star vanishes during intermission at the grand opera house.\n\nAs you step into their costume, you realize the play’s final act is not fiction—it is an assassination plot.",
            'excerpt' => 'Stepping in for a vanished opera star at intermission, the understudy discovers the final act is a real assassination plot.',
            'theme'   => 'Mystery / historical',
        ],
        [
            'title'   => 'Salvage Rights',
            'content' => "Your tiny tugboat claims legal salvage on a derelict dreadnought drifting in the asteroid belt.\n\nWhen the airlock cycles open, the ship’s AI greets you as its new captain—and refuses to let you leave.",
            'excerpt' => 'Your salvage tug boards a derelict dreadnought; its AI welcomes you as captain and seals the airlock behind you.',
            'theme'   => 'Space opera',
        ],
        [
            'title'   => 'The Quiet Room in the Library',
            'content' => "Every book checked out from the locked third-floor annex rewrites one minor detail of your past.\n\nYou only meant to fix a single mistake—until you notice someone else has been borrowing the same volume.",
            'excerpt' => 'A locked library annex holds books that revise your past—and someone else has been editing the same volume.',
            'theme'   => 'Speculative mystery',
        ],
        [
            'title'   => 'The Hound That Wouldn’t Bark',
            'content' => "A stray dog follows your character home from the train station and sits guarding the cellar stairs.\n\nThat night, something knocks from the other side of the cellar door.",
            'excerpt' => 'A stray dog follows you home and stands guard over the cellar stairs—then something knocks from below.',
            'theme'   => 'Supernatural suspense',
        ],
        [
            'title'   => 'Tea with the Villain',
            'content' => "Ten years after the great war ended, the hero recognizes their old nemesis running a quiet flower shop by the harbor.\n\nInstead of drawing a blade, the hero steps inside and rings the bell.",
            'excerpt' => 'Ten years after the war, a retired hero finds their old nemesis running a harbor flower shop—and steps inside.',
            'theme'   => 'Character study',
        ],
        [
            'title'   => 'The Salt Road',
            'content' => "Caravans cross the blinding salt flats only by starlight, guided by bell-ringers who listen to the ground.\n\nMidway across, the bells go silent and the stars reflect beneath your boots.",
            'excerpt' => 'Crossing the salt flats by starlight, the caravan’s warning bells fall silent and the ground turns to mirror.',
            'theme'   => 'Adventure',
        ],
        [
            'title'   => 'Memory Merchant',
            'content' => "You sell bottled skills—fencing, violin, foreign tongues—distilled from willing donors.\n\nA customer returns a vial claiming it still contains the donor’s unfinished grief.",
            'excerpt' => 'You sell bottled skills distilled from willing donors, until a buyer returns a vial carrying someone else’s grief.',
            'theme'   => 'Magical realism',
        ],
        [
            'title'   => 'The Ninth Floor',
            'content' => "Your apartment building has eight floors.\n\nAfter a late shift, you press the button without looking, the elevator climbs past eight, and the doors open onto warm cedar and the smell of woodsmoke.",
            'excerpt' => 'Your eight-story building’s elevator climbs to a ninth floor that smells of cedar and woodsmoke.',
            'theme'   => 'Portal fantasy',
        ],
        [
            'title'   => 'Last Ferry to Oakhaven',
            'content' => "The island ferry makes one final crossing before the autumn gale shuts the strait for a week.\n\nWrite about the passenger who buys a one-way ticket carrying nothing but a cello case.",
            'excerpt' => 'Before a week-long gale closes the strait, a passenger boards the final island ferry carrying only a cello case.',
            'theme'   => 'Slice of life / mystery',
        ],
        [
            'title'   => 'The Alchemist’s Apology',
            'content' => "Every potion you brew works—just slightly sideways.\n\nWhen the duke’s envoy demands a truth serum before sundown, your cauldron produces something unexpectedly honest.",
            'excerpt' => 'Your potions always work slightly sideways—and now the duke’s envoy demands a truth serum before sundown.',
            'theme'   => 'Cozy humor',
        ],
        [
            'title'   => 'Footprints in the Ash',
            'content' => "The volcano has slept for three centuries, leaving a gray plain around the monastery.\n\nAt dawn, fresh bare footprints lead down from the crater straight to your gate.",
            'excerpt' => 'At dawn, fresh bare footprints descend from a three-century dormant volcano straight to the monastery gate.',
            'theme'   => 'Epic fantasy',
        ],
        [
            'title'   => 'The Signal Lantern',
            'content' => "Every evening at eight, someone on the opposite cliff flashes a lantern in old maritime code.\n\nYou finally answer—and the reply begs you to check the house behind you.",
            'excerpt' => 'Someone across the cliff flashes old maritime code each night; when you answer, they tell you to look behind you.',
            'theme'   => 'Suspense',
        ],
        [
            'title'   => 'The Unbroken Oath',
            'content' => "A knight bound by a magical vow to protect the royal line discovers the sole surviving heir is a street pickpocket who wants nothing to do with the throne.",
            'excerpt' => 'An oath-bound knight discovers the kingdom’s last heir is a pickpocket who refuses to touch the crown.',
            'theme'   => 'Fantasy adventure',
        ],
        [
            'title'   => 'Static Between Stations',
            'content' => "Driving home across the desert at 2 a.m., your car radio locks onto a call-in show broadcasting from 1994.\n\nThe host reads out your license plate and asks why you left town.",
            'excerpt' => 'At 2 a.m. in the desert, your car radio tunes into a 1994 call-in show—and the host reads out your license plate.',
            'theme'   => 'Weird fiction',
        ],
        [
            'title'   => 'The Dungeon’s Caretaker',
            'content' => "Heroes plunder the ancient labyrinth every weekend and leave a terrible mess.\n\nWrite from the perspective of the tired custodian who resets the traps, feeds the slimes, and finds a hero’s lost diary.",
            'excerpt' => 'Resetting traps and feeding slimes after another raid, the dungeon’s tired custodian finds a hero’s lost diary.',
            'theme'   => 'LitRPG / comedy',
        ],
        [
            'title'   => 'The Heirloom Watch',
            'content' => "Your grandfather’s pocket watch runs backward whenever someone in the room is lying.\n\nAt the reading of his will, the hands begin to spin.",
            'excerpt' => 'Grandfather’s pocket watch runs backward near a lie; during the reading of his will, the hands begin to spin.',
            'theme'   => 'Cozy mystery',
        ],
        [
            'title'   => 'Where the Map Ends',
            'content' => "A skyship courier is hired to deliver a sealed wooden box past the storm wall.\n\nMid-flight, something inside the box begins tapping in rhythm with the compass needle.",
            'excerpt' => 'A skyship courier carries a sealed box past the storm wall—until something inside starts tapping in time with the compass.',
            'theme'   => 'Sky-pirate adventure',
        ],
        [
            'title'   => 'The Greenhouse at Winter’s Edge',
            'content' => "In a city locked in perpetual winter, one glass conservatory grows fruit from lost summers.\n\nThe caretaker offers you a single seed, on the condition you plant it where you are most afraid to return.",
            'excerpt' => 'In a city of endless winter, a conservatory keeper gives you a summer seed to plant where you fear returning most.',
            'theme'   => 'Lyrical fantasy',
        ],
        [
            'title'   => 'Three Coins for the Ferryman',
            'content' => "Everyone knows passage across the mist river costs two silver coins.\n\nThe boatman insists you owe three—because someone invisible boarded right behind you.",
            'excerpt' => 'Passage across the mist river costs two coins, yet the ferryman demands three because someone invisible boarded behind you.',
            'theme'   => 'Dark fantasy',
        ],
        [
            'title'   => 'The Last Bookstore on Orbit Six',
            'content' => "Paper books are contraband on a weight-rationed orbital station.\n\nWrite about the clandestine bookshop tucked inside Maintenance Bay 4 and the inspector who visits after hours.",
            'excerpt' => 'Paper books are contraband on Orbit Six—until the station inspector slips into the hidden shop in Maintenance Bay 4.',
            'theme'   => 'Cozy sci-fi',
        ],
        [
            'title'   => 'A Favor Owed to the Fae',
            'content' => "Years ago, as a child, you shared your lunch with a silver-eyed traveler in the woods.\n\nTonight, on the eve of the worst mistake of your adult life, they arrive to repay the meal.",
            'excerpt' => 'A silver-eyed traveler you fed as a child arrives on the eve of your worst adult mistake to repay the favor.',
            'theme'   => 'Folklore / fantasy',
        ],
        [
            'title'   => 'The Painter of Shadows',
            'content' => "A portrait artist discovers their newest charcoal sketches show not what people look like today, but who they will become if they never forgive themselves.",
            'excerpt' => 'A portrait artist’s charcoal sketches reveal who their sitters will become if they never forgive themselves.',
            'theme'   => 'Gothic literary',
        ],
        [
            'title'   => 'The Treaty of Rooftops',
            'content' => "Below street level the noble houses wage a cold war, while above the eaves the city’s messengers, thieves, and stray cats keep a fragile truce.\n\nTonight, a dropped parcel threatens to break it.",
            'excerpt' => 'High above a divided city’s eaves, messengers and thieves keep a rooftop truce—until a dropped parcel threatens war.',
            'theme'   => 'Heist / fantasy',
        ],
        [
            'title'   => 'The Unfinished Symphony',
            'content' => "A retired conductor inherits a trunk of sheet music from an estranged sibling.\n\nEvery time a musician plays the final movement, the room grows cold and clocks lose exactly four minutes.",
            'excerpt' => 'Playing the final movement of an inherited symphony chills the room and steals four minutes from every clock.',
            'theme'   => 'Supernatural mystery',
        ],
        [
            'title'   => 'Small Mercies in Wartime',
            'content' => "Two scouts from opposing armies take shelter in the same ruined mill during a freezing sleet.\n\nWrite the quiet conversation that changes how both of them see the morning.",
            'excerpt' => 'Opposing scouts shelter in a ruined mill during freezing sleet and share a conversation that reshapes the morning.',
            'theme'   => 'Historical drama',
        ],
        [
            'title'   => 'The Spare Key Under the Moonflower',
            'content' => "You inherit an overgrown cottage from an aunt you barely met.\n\nHer welcome note lists five chores—and warns that Chore #4 must always be done before the moonflowers open.",
            'excerpt' => 'An inherited cottage comes with a list of five chores—and a warning to finish Chore #4 before the moonflowers open.',
            'theme'   => 'Cozy supernatural',
        ],
        [
            'title'   => 'The Duplicate',
            'content' => "At the edge of a crowded plaza, you catch sight of someone wearing your exact face, your old scarf, and a scar you haven't earned yet.\n\nThey see you—and sprint.",
            'excerpt' => 'Across a crowded plaza, you spot someone with your exact face and a scar you haven’t earned yet—and they run.',
            'theme'   => 'Sci-Fi mystery',
        ],
        [
            'title'   => 'The Bell-Maker’s Apprentice',
            'content' => "Your master casts bronze bells whose tone can calm storms, wake sleepers, or shatter lies.\n\nDuring the night pour, a drop of something bright falls into the molten metal.",
            'excerpt' => 'During the casting of a magic bronze bell, a bright drop falls into the molten metal and changes its voice forever.',
            'theme'   => 'Craft fantasy',
        ],
        [
            'title'   => 'Dinner for Strangers',
            'content' => "Four strangers receive gilded invitations to an empty cliffside inn, each promised the one thing they lost.\n\nWhen dinner is served, the host’s chair remains empty—and a riddle sits beside every plate.",
            'excerpt' => 'Four strangers gather at a cliffside inn for a gilded dinner where the host is missing and a riddle sits by each plate.',
            'theme'   => 'Whodunit / mystery',
        ],
        [
            'title'   => 'The First Snow on Mars',
            'content' => "Dome Four’s weather dome was never supposed to snow.\n\nWrite about the night engineers, botanists, and children step outside into the first fragile snowfall on a red world.",
            'excerpt' => 'Dome Four was never supposed to snow, yet engineers, botanists, and children step into the first fragile flakes on Mars.',
            'theme'   => 'Hopepunk / Sci-Fi',
        ],
        [
            'title'   => 'The Wrong Door',
            'content' => "You've lived in the same place for years.\n\nToday, you discover a door you've never seen before.\n\nIt is unlocked.",
            'excerpt' => "You've lived in the same place for years. Today, you discover a door you've never seen before. It is unlocked.",
            'theme'   => 'Suspense',
        ],
    ];

    /**
     * @param list<array{title:string,content:string,excerpt:string,theme:string}> $catalog
     */
    $filtered = apply_filters('hw_arena_rotation_catalog', $catalog);
    if (!is_array($filtered) || $filtered === []) {
        return $catalog;
    }
    $out = [];
    foreach ($filtered as $row) {
        if (!is_array($row)) {
            continue;
        }
        $title = trim((string) ($row['title'] ?? ''));
        $content = trim((string) ($row['content'] ?? ''));
        if ($title === '' || $content === '') {
            continue;
        }
        $out[] = [
            'title'   => $title,
            'content' => $content,
            'excerpt' => trim((string) ($row['excerpt'] ?? '')),
            'theme'   => trim((string) ($row['theme'] ?? '')),
        ];
    }
    return $out !== [] ? $out : $catalog;
}

/**
 * Index of the next catalog entry after $last_title (wraps). Unknown title → 0.
 *
 * @param list<array{title:string,content?:string,excerpt?:string,theme?:string}> $catalog
 * @param string                                                                   $last_title
 * @return int
 */
function hw_arena_rotation_next_index(array $catalog, $last_title) {
    $n = count($catalog);
    if ($n === 0) {
        return 0;
    }
    $last_title = (string) $last_title;
    foreach ($catalog as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        if ((string) ($row['title'] ?? '') === $last_title) {
            return ((int) $i + 1) % $n;
        }
    }
    return 0;
}

/**
 * True when any published prompt is still in `scheduled` (future or due).
 * Admin-scheduled rows must win over auto-rotation.
 *
 * @phpstan-impure
 */
function hw_arena_has_scheduled_prompt(): bool {
    if (!defined('HW_ARENA_CPT')) {
        return false;
    }
    $ids = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'scheduled',
        'fields' => 'ids',
    ]);
    return !empty($ids);
}

/**
 * Most recently started prompt among active/closed/archived (for rotation order).
 *
 * @return WP_Post|null
 */
function hw_arena_latest_started_prompt() {
    if (!defined('HW_ARENA_CPT')) {
        return null;
    }
    $posts = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_query' => [
            [
                'key' => 'hw_prompt_status',
                'value' => ['active', 'closed', 'archived'],
                'compare' => 'IN',
            ],
        ],
        'meta_key' => 'hw_prompt_starts_at',
        'orderby' => 'meta_value',
        'meta_type' => 'DATETIME',
        'order' => 'DESC',
    ]);
    return !empty($posts[0]) && $posts[0] instanceof WP_Post ? $posts[0] : null;
}

/**
 * Create a new Weekly Prompt post from a rotation catalog row and activate it.
 *
 * @param array{title:string,content:string,excerpt?:string,theme?:string} $entry
 * @return int New prompt post ID, or 0 on failure.
 */
function hw_arena_start_rotation_prompt(array $entry) {
    if (!defined('HW_ARENA_CPT') || !function_exists('hw_arena_activate_prompt')) {
        return 0;
    }
    $title = trim((string) ($entry['title'] ?? ''));
    $content = (string) ($entry['content'] ?? '');
    if ($title === '' || trim($content) === '') {
        return 0;
    }

    $cfg = function_exists('hw_arena_config') ? hw_arena_config() : [];
    $days = max(1, (int) ($cfg['rotation_duration_days'] ?? 7));
    $now_ts = current_time('timestamp');
    $starts = wp_date('Y-m-d H:i:s', $now_ts);
    $ends = wp_date('Y-m-d H:i:s', $now_ts + ($days * DAY_IN_SECONDS));

    $id = wp_insert_post([
        'post_type'    => HW_ARENA_CPT,
        'post_status'  => 'publish',
        'post_title'   => $title,
        'post_content' => $content,
        'post_excerpt' => (string) ($entry['excerpt'] ?? ''),
        'post_author'  => 1,
    ], true);
    if (is_wp_error($id) || (int) $id <= 0) {
        return 0;
    }
    $id = (int) $id;

    update_post_meta($id, 'hw_prompt_starts_at', $starts);
    update_post_meta($id, 'hw_prompt_ends_at', $ends);
    update_post_meta($id, 'hw_prompt_theme', (string) ($entry['theme'] ?? ''));
    update_post_meta($id, 'hw_prompt_voting_enabled', 1);
    update_post_meta($id, 'hw_prompt_leaderboard_enabled', 1);
    update_post_meta($id, 'hw_prompt_points_enabled', 1);
    update_post_meta($id, 'hw_prompt_status', 'scheduled');

    if (!hw_arena_activate_prompt($id)) {
        return 0;
    }
    return $id;
}

/**
 * When nothing is active and nothing is scheduled, start the next rotation week.
 *
 * @return int Active prompt ID after ensure (0 if still none).
 */
function hw_arena_ensure_active_prompt() {
    if (!defined('HW_ARENA_CPT')) {
        return 0;
    }
    $active = function_exists('hw_arena_get_active_prompt')
        ? hw_arena_get_active_prompt()
        : null;
    if ($active instanceof WP_Post) {
        return (int) $active->ID;
    }
    // Prefer any admin-scheduled prompt over inventing a rotation week.
    if (hw_arena_has_scheduled_prompt()) {
        return 0;
    }

    $catalog = hw_arena_rotation_catalog();
    if ($catalog === []) {
        return 0;
    }

    if (get_transient('hw_arena_rotating')) {
        return 0;
    }
    set_transient('hw_arena_rotating', 1, 30);

    // Re-check after the lock — another request may have started a week.
    $active = function_exists('hw_arena_get_active_prompt')
        ? hw_arena_get_active_prompt()
        : null;
    if ($active instanceof WP_Post) {
        delete_transient('hw_arena_rotating');
        return (int) $active->ID;
    }
    if (hw_arena_has_scheduled_prompt()) {
        delete_transient('hw_arena_rotating');
        return 0;
    }

    $last = hw_arena_latest_started_prompt();
    $last_title = $last instanceof WP_Post ? get_the_title($last) : '';
    $idx = hw_arena_rotation_next_index($catalog, $last_title);
    $entry = $catalog[$idx] ?? $catalog[0];
    $new_id = hw_arena_start_rotation_prompt($entry);
    delete_transient('hw_arena_rotating');
    return $new_id > 0 ? $new_id : 0;
}

/**
 * Heal an empty queue on the Weekly Prompt hub / home without waiting for cron.
 */
function hw_arena_maybe_ensure_active_on_front(): void {
    if (is_admin()) {
        return;
    }
    $on_hub = function_exists('hw_arena_is_page') && hw_arena_is_page();
    $on_home = function_exists('is_front_page') && (is_front_page() || is_home());
    if (!$on_hub && !$on_home) {
        return;
    }
    hw_arena_ensure_active_prompt();
}
add_action('wp', 'hw_arena_maybe_ensure_active_on_front', 5);

/**
 * Structured Content Warning catalog for Weekly Prompt entries.
 *
 * @return array<string,string>
 */
function hw_arena_content_warning_options() {
    return [
        'violence' => __('Violence / Gore', 'default'),
        'dark_themes' => __('Dark Themes / Grief', 'default'),
        'profanity' => __('Strong Language', 'default'),
        'mature' => __('Mature Themes', 'default'),
        'spoilers' => __('Spoilers', 'default'),
        'horror' => __('Horror / Disturbing Imagery', 'default'),
    ];
}

/**
 * Sanitize structured content warnings from array or CSV string.
 *
 * @param mixed $raw
 * @return list<string>
 */
function hw_arena_sanitize_content_warnings($raw) {
    $allowed = array_keys(hw_arena_content_warning_options());
    $items = is_array($raw) ? $raw : explode(',', (string) $raw);
    $out = [];
    foreach ($items as $item) {
        $key = sanitize_key((string) trim((string) $item));
        if ($key !== '' && in_array($key, $allowed, true) && !in_array($key, $out, true)) {
            $out[] = $key;
        }
    }
    return $out;
}

/**
 * Strip inline prompt formatting syntax (**, *, standalone ***) for word count & excerpts.
 */
function hw_arena_strip_inline_markup($text) {
    $s = (string) $text;
    $s = (string) preg_replace('/^\s*(\*{3,}|-{3,})\s*$/m', ' ', $s);
    $s = (string) preg_replace('/\*\*([^*\r\n]+?)\*\*/u', '$1', $s);
    $s = (string) preg_replace('/\*([^*\r\n]+?)\*/u', '$1', $s);
    return $s;
}

/**
 * Safely convert prompt formatting (Bold **, Italic *, Scene Break ***) into sanitized HTML.
 */
function hw_arena_format_entry_html($content) {
    $clean = wp_kses_post((string) $content);
    $clean = str_replace(["\r\n", "\r"], "\n", $clean);
    $clean = (string) preg_replace('/^[ \t]*(\*{3,}|-{3,})[ \t]*$/m', "\n\n<hr class=\"wp2-scene-break\" />\n\n", $clean);
    $clean = (string) preg_replace('/\*\*([^*\n]+?)\*\*/u', '<strong>$1</strong>', $clean);
    $clean = (string) preg_replace('/(?<!\*)\*([^*\n]+?)\*(?!\*)/u', '<em>$1</em>', $clean);
    $html = function_exists('wpautop') ? wpautop($clean) : nl2br($clean);
    return wp_kses_post($html);
}

/**
 * Check UGC ban standing for Weekly Prompt writing/editing actions.
 *
 * @return array{ok:bool,message:string}
 */
function hw_arena_user_can_submit($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return ['ok' => false, 'message' => __('Login required.', 'default')];
    }
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($user_id)) {
        return [
            'ok' => false,
            'message' => __('Your account is currently restricted from submitting or editing Weekly Prompt entries.', 'default'),
        ];
    }
    return ['ok' => true, 'message' => ''];
}

/**
 * Check whether a published entry is still within the post-submit typo edit grace window.
 *
 * @param array<string,mixed>|null $sub
 * @param string                   $prompt_status
 * @param int                      $now_ts
 * @return array{allowed:bool,seconds_left:int,grace_minutes:int}
 */
function hw_arena_can_edit_published($sub, $prompt_status = 'active', $now_ts = 0) {
    $cfg = hw_arena_config();
    $grace_min = max(0, (int) ($cfg['edit_grace_minutes'] ?? 15));
    if (!is_array($sub) || (string) ($sub['status'] ?? '') !== 'published' || $prompt_status !== 'active' || $grace_min <= 0) {
        return ['allowed' => false, 'seconds_left' => 0, 'grace_minutes' => $grace_min];
    }
    $submitted = (string) ($sub['submitted_at'] ?? '');
    if ($submitted === '') {
        return ['allowed' => false, 'seconds_left' => 0, 'grace_minutes' => $grace_min];
    }
    $sub_ts = strtotime($submitted);
    if (!$sub_ts) {
        return ['allowed' => false, 'seconds_left' => 0, 'grace_minutes' => $grace_min];
    }
    $now_ts = $now_ts > 0 ? (int) $now_ts : (int) current_time('timestamp');
    $left = ($sub_ts + ($grace_min * 60)) - $now_ts;
    return [
        'allowed' => $left > 0,
        'seconds_left' => max(0, (int) $left),
        'grace_minutes' => $grace_min,
    ];
}

/**
 * Deterministic per-user/session daily seed for Fair Shuffle browsing.
 */
function hw_arena_fair_shuffle_seed($prompt_id, $user_id = 0, $session_salt = '') {
    $prompt_id = (int) $prompt_id;
    $user_id = (int) $user_id;
    $day = gmdate('Y-m-d');
    if ($user_id > 0) {
        $key = 'hw_fair:' . $prompt_id . ':u' . $user_id . ':' . $day;
    } else {
        $salt = (string) $session_salt;
        if ($salt === '' && !empty($_COOKIE['hw_guest_key'])) {
            $salt = sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
        }
        $key = 'hw_fair:' . $prompt_id . ':g' . ($salt !== '' ? $salt : gmdate('Y-m-d-H')) . ':' . $day;
    }
    return abs((int) crc32($key)) % 2147483647;
}

/**
 * Pure comparator helper for Fair Shuffle / Needs Votes:
 * lower vote_count first, deterministic pseudo-random tie-break by seed + entry id.
 *
 * @param list<array<string,mixed>> $entries
 * @param int                       $seed
 * @return list<array<string,mixed>>
 */
function hw_arena_fair_sort_entries(array $entries, $seed) {
    $seed = (int) $seed;
    usort($entries, static function ($a, $b) use ($seed) {
        $va = (int) ($a['vote_count'] ?? 0);
        $vb = (int) ($b['vote_count'] ?? 0);
        if ($va !== $vb) {
            return $va <=> $vb;
        }
        $ha = (int) sprintf('%u', crc32($seed . ':' . (int) ($a['id'] ?? 0)));
        $hb = (int) sprintf('%u', crc32($seed . ':' . (int) ($b['id'] ?? 0)));
        if ($ha !== $hb) {
            return $ha <=> $hb;
        }
        return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
    });
    return $entries;
}

/**
 * Sequential prompt number (explicit meta or ISO week number fallback).
 */
function hw_arena_prompt_number($prompt_id) {
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0) {
        return 0;
    }
    $explicit = (int) get_post_meta($prompt_id, 'hw_prompt_number', true);
    if ($explicit > 0) {
        return $explicit;
    }
    $wk = hw_arena_week_key_for_prompt($prompt_id);
    $n = (int) substr($wk, -2);
    return $n > 0 ? $n : $prompt_id;
}
