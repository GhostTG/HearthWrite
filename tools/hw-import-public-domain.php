<?php
/**
 * HearthWrite — Public-Domain Library Importer (Project Gutenberg).
 *
 * CLI one-shot: downloads ~25 public-domain classics from Project Gutenberg,
 * parses them into chapters, and imports them as published Hearthwrite
 * stories + chapters (faithful title/author/year/synopsis/genre/chapters).
 *
 * Usage (from this directory or any path):
 *   php tools/hw-import-public-domain.php                  # import all
 *   php tools/hw-import-public-domain.php --dry-run        # download+parse, no DB writes
 *   php tools/hw-import-public-domain.php --only 43,84     # import only these Gutenberg IDs
 *   php tools/hw-import-public-domain.php --reimport --only 236   # replace only these books
 *   php tools/hw-import-public-domain.php --reimport       # replace every book in the list
 *
 * --reimport replaces a book only after its new text has downloaded and parsed,
 * and only the books being processed (all of them, or just the --only IDs).
 * The old story is deleted together with its chapters and cover.
 *
 * Idempotent: stories carry `hw_pd_gutenberg_id` meta and are skipped on re-run.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

if (empty($_SERVER['HTTP_HOST'])) { $_SERVER['HTTP_HOST'] = 'localhost'; }
if (empty($_SERVER['SERVER_NAME'])) { $_SERVER['SERVER_NAME'] = 'localhost'; }
if (empty($_SERVER['REQUEST_URI'])) { $_SERVER['REQUEST_URI'] = '/'; }
if (!defined('DISABLE_WP_CRON')) { define('DISABLE_WP_CRON', true); }

@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '768M');
set_time_limit(0);

require dirname(__DIR__) . '/wp-load.php';

if (!function_exists('wp_insert_post')) {
    fwrite(STDERR, "WordPress did not load.\n");
    exit(1);
}

/* ═══════════════════════════════════════════════════════════════════
   CONFIG — 25 public-domain classics
   ═══════════════════════════════════════════════════════════════════ */

// Genre slug => label. IDs are resolved at runtime from the DB.
$HW_PD_BOOKS = [
    [
        'id' => 1342, 'title' => 'Pride and Prejudice', 'author' => 'Jane Austen', 'year' => 1813,
        'genres' => ['Romance', 'Drama'], 'rating' => 'everyone',
        'synopsis' => 'Elizabeth Bennet, the spirited second daughter of a country gentleman, spars with the proud and wealthy Mr. Darcy while her sisters seek advantageous marriages. As first impressions give way to understanding, Jane Austen unfolds her sharpest and most beloved comedy of manners.',
    ],
    [
        'id' => 84, 'title' => 'Frankenstein; Or, The Modern Prometheus', 'author' => 'Mary Shelley', 'year' => 1818,
        'genres' => ['Horror', 'Science Fiction'], 'rating' => 'teen',
        'synopsis' => 'Driven by ambition, young scientist Victor Frankenstein assembles a living creature from dead flesh and recoils in horror at what he has made. The Creature\'s lonely quest for compassion and revenge becomes a harrowing meditation on creation, responsibility, and what truly makes a monster.',
    ],
    [
        'id' => 43, 'title' => 'The Strange Case of Dr. Jekyll and Mr. Hyde', 'author' => 'Robert Louis Stevenson', 'year' => 1886,
        'genres' => ['Horror', 'Mystery'], 'rating' => 'teen',
        'synopsis' => 'Respected London doctor Henry Jekyll devises a potion that separates his good and evil natures, unleashing the brutish Edward Hyde. As Hyde\'s crimes mount, lawyer Gabriel Utterson uncovers the horrifying truth that binds the two men together.',
    ],
    [
        'id' => 35, 'title' => 'The Time Machine', 'author' => 'H. G. Wells', 'year' => 1895,
        'genres' => ['Science Fiction'], 'rating' => 'everyone',
        'synopsis' => 'A Victorian inventor travels more than eight hundred thousand years into the future and finds humanity divided into the gentle Eloi and the subterranean Morlocks. His journey grows steadily darker as he realizes the far future holds terror, not utopia.',
    ],
    [
        'id' => 36, 'title' => 'The War of the Worlds', 'author' => 'H. G. Wells', 'year' => 1898,
        'genres' => ['Science Fiction', 'Thriller'], 'rating' => 'teen',
        'synopsis' => 'When Martians land in England, their heat-rays and towering fighting machines lay waste to everything in their path. One narrator\'s desperate flight chronicles humanity\'s struggle against a superior and merciless invader.',
    ],
    [
        'id' => 5230, 'title' => 'The Invisible Man', 'author' => 'H. G. Wells', 'year' => 1897,
        'genres' => ['Science Fiction', 'Thriller'], 'rating' => 'teen',
        'synopsis' => 'Scientist Griffin discovers how to make himself invisible but not how to reverse the process, and his descent into isolation, violence, and madness terrorizes a quiet rural English town.',
    ],
    [
        'id' => 159, 'title' => 'The Island of Doctor Moreau', 'author' => 'H. G. Wells', 'year' => 1896,
        'genres' => ['Science Fiction', 'Horror'], 'rating' => 'teen',
        'synopsis' => 'Shipwrecked Edward Prendick lands on a remote island where the brilliant and amoral Dr. Moreau surgically transforms animals into human-like beings. What begins as scientific curiosity curdles into nightmare.',
    ],
    [
        'id' => 120, 'title' => 'Treasure Island', 'author' => 'Robert Louis Stevenson', 'year' => 1883,
        'genres' => ['Adventure'], 'rating' => 'everyone',
        'synopsis' => 'Young Jim Hawkins finds a pirate\'s map and joins a voyage to a distant island in search of buried treasure. Aboard ship, the charming cook Long John Silver plots mutiny in this classic tale of adventure and treachery.',
    ],
    [
        'id' => 244, 'title' => 'A Study in Scarlet', 'author' => 'Arthur Conan Doyle', 'year' => 1887,
        'genres' => ['Mystery'], 'rating' => 'everyone',
        'synopsis' => 'Sherlock Holmes and Dr. Watson meet for the first time and take rooms at 221B Baker Street. Their first case together — a murder in an empty house — leads from the streets of London to the deserts of the American West.',
    ],
    [
        'id' => 2097, 'title' => 'The Sign of the Four', 'author' => 'Arthur Conan Doyle', 'year' => 1890,
        'genres' => ['Mystery'], 'rating' => 'everyone',
        'synopsis' => 'A young woman\'s missing father, a stolen treasure from India, and a one-legged man with a blowpipe draw Holmes and Watson into a case of greed, betrayal, and revenge.',
    ],
    [
        'id' => 11, 'title' => 'Alice\'s Adventures in Wonderland', 'author' => 'Lewis Carroll', 'year' => 1865,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'synopsis' => 'Bored on a riverbank, young Alice follows a White Rabbit down a rabbit hole into a topsy-turvy world of talking animals, mad tea parties, and a capricious Queen. Wonderland\'s dream-logic has delighted readers since 1865.',
    ],
    [
        'id' => 12, 'title' => 'Through the Looking-Glass', 'author' => 'Lewis Carroll', 'year' => 1871,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'synopsis' => 'Alice steps through the drawing-room mirror into a chessboard world where everything runs backward. As she journeys from pawn to queen, she meets Tweedledum and Tweedledee, Humpty Dumpty, and the gentle White Knight.',
    ],
    [
        'id' => 55, 'title' => 'The Wonderful Wizard of Oz', 'author' => 'L. Frank Baum', 'year' => 1900,
        'genres' => ['Fantasy', 'Adventure'], 'rating' => 'everyone',
        'synopsis' => 'A cyclone carries Dorothy and her dog Toto from Kansas to the magical Land of Oz. To find her way home, she follows the Yellow Brick Road with a Scarecrow, a Tin Woodman, and a Cowardly Lion to seek the great Wizard.',
    ],
    [
        'id' => 16, 'title' => 'Peter Pan', 'author' => 'J. M. Barrie', 'year' => 1911,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'synopsis' => 'Wendy Darling and her brothers fly away with Peter Pan to Neverland, an island of fairies, pirates, and lost boys. There they battle Captain Hook and confront the choice between eternal childhood and growing up.',
    ],
    [
        'id' => 174, 'title' => 'The Picture of Dorian Gray', 'author' => 'Oscar Wilde', 'year' => 1890,
        'genres' => ['Drama', 'Horror'], 'rating' => 'teen',
        'synopsis' => 'Beautiful young Dorian Gray wishes his portrait would age instead of him — and the wish comes true. As he sinks into a life of sin and excess, the hidden picture records the corruption his face never shows.',
    ],
    [
        'id' => 215, 'title' => 'The Call of the Wild', 'author' => 'Jack London', 'year' => 1903,
        'genres' => ['Adventure'], 'rating' => 'everyone',
        'synopsis' => 'Stolen from a comfortable California home, Buck is thrust into the brutal life of a Yukon sled dog during the Klondike gold rush. Stripped of civilization, he answers the primal call of the wild.',
    ],
    [
        'id' => 46, 'title' => 'A Christmas Carol', 'author' => 'Charles Dickens', 'year' => 1843,
        'genres' => ['Fantasy', 'Drama'], 'rating' => 'everyone',
        'synopsis' => 'Miserly Ebenezer Scrooge is visited by the ghost of his partner Jacob Marley and the Spirits of Christmas Past, Present, and Yet to Come. One night of visions teaches a cold heart to find warmth again.',
    ],
    [
        'id' => 41, 'title' => 'The Legend of Sleepy Hollow', 'author' => 'Washington Irving', 'year' => 1820,
        'genres' => ['Horror', 'Fantasy'], 'rating' => 'everyone', 'short' => true,
        'synopsis' => 'Superstitious schoolmaster Ichabod Crane courts Katrina Van Tassel in the haunted glen of Sleepy Hollow, only to meet a terrifying rival — the Headless Horseman — on a fateful ride home.',
    ],
    [
        'id' => 1952, 'title' => 'The Yellow Wallpaper', 'author' => 'Charlotte Perkins Gilman', 'year' => 1892,
        'genres' => ['Horror'], 'rating' => 'teen', 'short' => true,
        'synopsis' => 'Confined by her husband to a room with yellow wallpaper as a "rest cure," a woman\'s journal records her slow descent into obsession and madness. A landmark story of patriarchal control and mental illness.',
    ],
    [
        'id' => 209, 'title' => 'The Turn of the Screw', 'author' => 'Henry James', 'year' => 1898,
        'genres' => ['Horror'], 'rating' => 'teen',
        'synopsis' => 'A young governess arrives at a remote English estate to care for two orphaned children. She becomes convinced the house is haunted by ghosts with designs on her charges — but the true horror may lie elsewhere.',
    ],
    [
        'id' => 64317, 'title' => 'The Great Gatsby', 'author' => 'F. Scott Fitzgerald', 'year' => 1925,
        'genres' => ['Drama', 'Romance'], 'rating' => 'everyone',
        'synopsis' => 'Mysterious millionaire Jay Gatsby throws lavish parties on Long Island, hoping to recapture the love of Daisy Buchanan. Narrator Nick Carraway witnesses the glittering — and hollow — promise of the American Dream.',
    ],
    [
        'id' => 74, 'title' => 'The Adventures of Tom Sawyer', 'author' => 'Mark Twain', 'year' => 1876,
        'genres' => ['Adventure', 'Comedy'], 'rating' => 'everyone',
        'synopsis' => 'Mischievous Tom Sawyer skips school, chases adventure on the Mississippi, and falls for Becky Thatcher. Along with his friend Huck Finn, he stumbles into a mystery that tests his courage.',
    ],
    [
        'id' => 910, 'title' => 'White Fang', 'author' => 'Jack London', 'year' => 1906,
        'genres' => ['Adventure'], 'rating' => 'everyone',
        'synopsis' => 'Born wild in the Yukon, the wolf-dog White Fang endures hardship and cruelty at the hands of men before a kind master earns his loyalty. A gripping tale of the wild tamed by love.',
    ],
    [
        'id' => 2852, 'title' => 'The Hound of the Baskervilles', 'author' => 'Arthur Conan Doyle', 'year' => 1902,
        'genres' => ['Mystery', 'Horror'], 'rating' => 'teen',
        'synopsis' => 'Sherlock Holmes investigates the death of Sir Charles Baskerville, found dead on the moors with the footprints of a gigantic hound nearby. A family curse and a spectral beast haunt the foggy Devonshire landscape.',
    ],
    [
        'id' => 17396, 'title' => 'The Secret Garden', 'author' => 'Frances Hodgson Burnett', 'year' => 1911,
        'genres' => ['Drama', 'Fantasy'], 'rating' => 'everyone',
        'synopsis' => 'Orphaned and spoiled, Mary Lennox is sent to her uncle\'s bleak Yorkshire estate. She discovers a hidden, locked garden and, with new friends, brings it — and herself — back to life.',
    ],
];

/*
 * Second batch — 25 more public-domain classics, spread evenly across the ten
 * core genres (2–3 each). `tags` are Hearthwrite story_tag labels drawn from the
 * starter vocabulary so they resolve to the correct category (trope / setting /
 * protagonist / theme / tone / narrative_style).
 */
$HW_PD_BOOKS_MORE = [
    // ── Fantasy (3) ────────────────────────────────────────────────
    [
        'id' => 236, 'title' => 'The Jungle Book', 'author' => 'Rudyard Kipling', 'year' => 1894,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'tags' => ['Found Family', 'Coming of Age', 'Episodic', 'Wholesome'],
        'synopsis' => 'Orphaned boy Mowgli is raised by wolves in the Indian jungle, learning its laws from Baloo the bear and Bagheera the panther while the tiger Shere Khan hunts him. Kipling\'s tales explore freedom, belonging, and the pull between the wild and civilization.',
    ],
    [
        'id' => 289, 'title' => 'The Wind in the Willows', 'author' => 'Kenneth Grahame', 'year' => 1908,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'tags' => ['Slice of Life', 'Found Family', 'Lighthearted', 'Wholesome'],
        'synopsis' => 'Mole, Rat, Toad, and Badger share gentle adventures along the riverbank and in the Wild Wood. When the irrepressible Toad\'s motorcar obsession lands him in trouble, his friends must rescue both his home and his good name.',
    ],
    [
        'id' => 708, 'title' => 'The Princess and the Goblin', 'author' => 'George MacDonald', 'year' => 1872,
        'genres' => ['Fantasy'], 'rating' => 'everyone',
        'tags' => ['Coming of Age', 'High Fantasy', 'Wholesome'],
        'synopsis' => 'Young Princess Irene, aided by her mysterious great-great-grandmother and the miner boy Curdie, discovers a race of goblins plotting beneath the mountain. George MacDonald\'s fairy tale is a classic of courage, trust, and quiet magic.',
    ],

    // ── Science-Fiction (3) ────────────────────────────────────────
    [
        'id' => 164, 'title' => 'Twenty Thousand Leagues Under the Sea', 'author' => 'Jules Verne', 'year' => 1870,
        'genres' => ['Science Fiction'], 'rating' => 'everyone',
        'tags' => ['Third Person', 'Survival', 'Futuristic'],
        'synopsis' => 'Professor Aronnax, his servant Conseil, and harpooner Ned Land are taken aboard the submarine Nautilus by the enigmatic Captain Nemo. Their journey beneath the world\'s oceans becomes a voyage of wonders and deepening peril.',
    ],
    [
        'id' => 97, 'title' => 'Flatland', 'author' => 'Edwin A. Abbott', 'year' => 1884,
        'genres' => ['Science Fiction'], 'rating' => 'everyone',
        'tags' => ['First Person', 'Satire', 'Alternate World', 'Satirical Comedy'],
        'synopsis' => 'A Square living in a two-dimensional world of geometric beings encounters the third dimension and struggles to imagine what lies beyond his own plane. Abbott\'s mathematical satire remains a brilliant allegory of perception and social hierarchy.',
    ],
    [
        'id' => 139, 'title' => 'The Lost World', 'author' => 'Arthur Conan Doyle', 'year' => 1912,
        'genres' => ['Science Fiction'], 'rating' => 'everyone',
        'tags' => ['Third Person', 'Survival', 'Alternate World'],
        'synopsis' => 'Professor Challenger leads an expedition to a remote South American plateau where dinosaurs and prehistoric creatures still roam. What begins as a scientific quest becomes a fight for survival in a forgotten world.',
    ],

    // ── Romance (2) ────────────────────────────────────────────────
    [
        'id' => 768, 'title' => 'Wuthering Heights', 'author' => 'Emily Bronte', 'year' => 1847,
        'genres' => ['Romance'], 'rating' => 'teen',
        'tags' => ['Revenge', 'Dark', 'Angst', 'Multiple POV'],
        'synopsis' => 'The passionate, doomed bond between Catherine Earnshaw and the foundling Heathcliff wreaks havoc across two generations on the Yorkshire moors. Emily Bronte\'s only novel is a dark masterpiece of love, revenge, and obsession.',
    ],
    [
        'id' => 1260, 'title' => 'Jane Eyre', 'author' => 'Charlotte Bronte', 'year' => 1847,
        'genres' => ['Romance'], 'rating' => 'teen',
        'tags' => ['Female Lead', 'First Person', 'Coming of Age', 'Slow Burn Romance'],
        'synopsis' => 'Orphaned and plain, Jane Eyre endures hardship to become a governess at Thornfield Hall, where she falls for the brooding Mr. Rochester. But his house hides a secret that will test her independence and integrity.',
    ],

    // ── Mystery (3) ────────────────────────────────────────────────
    [
        'id' => 1661, 'title' => 'The Adventures of Sherlock Holmes', 'author' => 'Arthur Conan Doyle', 'year' => 1892,
        'genres' => ['Mystery'], 'rating' => 'everyone',
        'tags' => ['Murder Mystery', 'Detective Lead', 'First Person', 'Episodic'],
        'synopsis' => 'Sherlock Holmes and Dr. Watson take on twelve celebrated cases, from the Red-headed League to the Speckled Band. These stories established the detective genre and its most famous partnership.',
    ],
    [
        'id' => 583, 'title' => 'The Woman in White', 'author' => 'Wilkie Collins', 'year' => 1859,
        'genres' => ['Mystery'], 'rating' => 'everyone',
        'tags' => ['Conspiracy', 'Multiple POV', 'Historical'],
        'synopsis' => 'Drawing master Walter Hartright encounters a mysterious woman in white on a moonlit London road and is drawn into a conspiracy of stolen identity and inheritance. Wilkie Collins\' sensation novel is among the earliest mystery thrillers.',
    ],
    [
        'id' => 155, 'title' => 'The Moonstone', 'author' => 'Wilkie Collins', 'year' => 1868,
        'genres' => ['Mystery'], 'rating' => 'everyone',
        'tags' => ['Artifact Hunting', 'Murder Mystery', 'Multiple POV', 'Historical'],
        'synopsis' => 'A priceless Indian diamond vanishes from a Yorkshire country house on the night of Rachel Verinder\'s birthday, leaving suspicion on everyone present. Told through multiple narrators, this is widely considered the first English detective novel.',
    ],

    // ── Thriller (2) ───────────────────────────────────────────────
    [
        'id' => 558, 'title' => 'The Thirty-Nine Steps', 'author' => 'John Buchan', 'year' => 1915,
        'genres' => ['Thriller'], 'rating' => 'teen',
        'tags' => ['Conspiracy', 'Action Heavy', 'First Person', 'Tense'],
        'synopsis' => 'Richard Hannay, bored with London, is pulled into a web of murder, espionage, and a mysterious cipher when a stranger is killed in his flat. Pursued across Scotland, he must unmask a conspiracy to steal Britain\'s secrets.',
    ],
    [
        'id' => 1184, 'title' => 'The Count of Monte Cristo', 'author' => 'Alexandre Dumas', 'year' => 1844,
        'genres' => ['Thriller'], 'rating' => 'teen',
        'tags' => ['Revenge', 'Betrayal', 'Third Person', 'Historical'],
        'synopsis' => 'Wrongfully imprisoned Edmond Dantes escapes after fourteen years with a hidden treasure and reinvents himself as the Count of Monte Cristo. His meticulous campaign of revenge and eventual reckoning is one of literature\'s great sagas.',
    ],

    // ── Horror (2) ─────────────────────────────────────────────────
    [
        'id' => 345, 'title' => 'Dracula', 'author' => 'Bram Stoker', 'year' => 1897,
        'genres' => ['Horror'], 'rating' => 'teen',
        'tags' => ['Dark', 'Multiple POV', 'Paranormal Investigation', 'Atmospheric'],
        'synopsis' => 'Jonathan Harker visits a Transylvanian castle to assist Count Dracula, only to find himself a prisoner of a vampire. The Count\'s pursuit of Harker\'s fiancee and her friends becomes a battle of wits and wills.',
    ],
    [
        'id' => 175, 'title' => 'The Phantom of the Opera', 'author' => 'Gaston Leroux', 'year' => 1910,
        'genres' => ['Horror'], 'rating' => 'teen',
        'tags' => ['Forbidden Love', 'Dark', 'Melancholic', 'Historical'],
        'synopsis' => 'Beneath the Paris Opera House, a disfigured musical genius known as the Phantom exerts a terrifying hold over the young singer Christine. His love, obsession, and cruelty fuel a Gothic romance of music and madness.',
    ],

    // ── Adventure (3) ──────────────────────────────────────────────
    [
        'id' => 103, 'title' => 'Around the World in Eighty Days', 'author' => 'Jules Verne', 'year' => 1873,
        'genres' => ['Adventure'], 'rating' => 'everyone',
        'tags' => ['Episodic', 'Hopeful', 'Third Person'],
        'synopsis' => 'Phlegmatic Englishman Phileas Fogg wagers half his fortune that he can circle the globe in eighty days. With his valet Passepartout, he races trains, ships, and elephants — pursued by a detective convinced he is a thief.',
    ],
    [
        'id' => 2166, 'title' => 'King Solomon\'s Mines', 'author' => 'H. Rider Haggard', 'year' => 1885,
        'genres' => ['Adventure'], 'rating' => 'teen',
        'tags' => ['Artifact Hunting', 'Survival', 'First Person', 'Historical'],
        'synopsis' => 'Big-game hunter Allan Quatermain leads an expedition into uncharted Africa to find a missing brother and the fabled diamond mines of King Solomon. The journey descends into tribal war and a lost kingdom.',
    ],
    [
        'id' => 95, 'title' => 'The Prisoner of Zenda', 'author' => 'Anthony Hope', 'year' => 1894,
        'genres' => ['Adventure'], 'rating' => 'everyone',
        'tags' => ['Political Intrigue', 'Third Person', 'Historical'],
        'synopsis' => 'English gentleman Rudolf Rassendyll, visiting Ruritania, discovers he is the exact double of the soon-to-be-crowned king. When the king is abducted, Rudolf must impersonate him to save the throne.',
    ],

    // ── Action (2) ─────────────────────────────────────────────────
    [
        'id' => 1257, 'title' => 'The Three Musketeers', 'author' => 'Alexandre Dumas', 'year' => 1844,
        'genres' => ['Action'], 'rating' => 'teen',
        'tags' => ['Action Heavy', 'Found Family', 'Loyalty', 'Historical'],
        'synopsis' => 'Young d\'Artagnan travels to Paris to join the King\'s Musketeers and befriends Athos, Porthos, and Aramis. Together they foil the schemes of Cardinal Richelieu and the treacherous Milady de Winter.',
    ],
    [
        'id' => 60, 'title' => 'The Scarlet Pimpernel', 'author' => 'Baroness Orczy', 'year' => 1905,
        'genres' => ['Action'], 'rating' => 'everyone',
        'tags' => ['Political Intrigue', 'Justice', 'Third Person', 'Historical'],
        'synopsis' => 'During the French Revolution, a mysterious Englishman known as the Scarlet Pimpernel smuggles doomed aristocrats to safety. The elusive hero\'s identity becomes the obsession of the French agent Chauvelin.',
    ],

    // ── Drama (3) ──────────────────────────────────────────────────
    [
        'id' => 2554, 'title' => 'Crime and Punishment', 'author' => 'Fyodor Dostoevsky', 'year' => 1866,
        'genres' => ['Drama'], 'rating' => 'teen',
        'tags' => ['Morally Gray Protagonist', 'Redemption', 'Dark', 'Psychological Horror'],
        'synopsis' => 'Impoverished ex-student Raskolnikov commits a murder he believes justified by intellect, only to be consumed by guilt and paranoia. Dostoevsky\'s psychological novel is a profound study of crime, conscience, and redemption.',
    ],
    [
        'id' => 1399, 'title' => 'Anna Karenina', 'author' => 'Leo Tolstoy', 'year' => 1877,
        'genres' => ['Drama'], 'rating' => 'teen',
        'tags' => ['Toxic Relationship', 'Loss', 'Melancholic', 'Multiple POV'],
        'synopsis' => 'Anna Karenina leaves her husband for the dashing Count Vronsky, defying Russian society and setting her happiness against its rigid judgment. Tolstoy\'s epic weaves her tragedy with the steadier love of Levin and Kitty.',
    ],
    [
        'id' => 160, 'title' => 'The Awakening', 'author' => 'Kate Chopin', 'year' => 1899,
        'genres' => ['Drama'], 'rating' => 'teen',
        'tags' => ['Female Lead', 'Identity', 'Freedom', 'Melancholic'],
        'synopsis' => 'Edna Pontellier, a New Orleans wife and mother, awakens to her own desires and independence over one transformative summer. Kate Chopin\'s landmark novel of a woman\'s self-discovery scandalized its era.',
    ],

    // ── Comedy (2) ─────────────────────────────────────────────────
    [
        'id' => 308, 'title' => 'Three Men in a Boat', 'author' => 'Jerome K. Jerome', 'year' => 1889,
        'genres' => ['Comedy'], 'rating' => 'everyone',
        'tags' => ['Satirical Comedy', 'Slice of Life', 'First Person', 'Lighthearted'],
        'synopsis' => 'Three friends and a dog set out on a boating holiday up the Thames, expecting idyllic leisure and finding comic misadventure. Jerome\'s rambling, self-deprecating humor has made it an enduring comic classic.',
    ],
    [
        'id' => 1026, 'title' => 'The Diary of a Nobody', 'author' => 'George Grossmith', 'year' => 1892,
        'genres' => ['Comedy'], 'rating' => 'everyone',
        'tags' => ['Satirical Comedy', 'Slice of Life', 'First Person', 'Lighthearted'],
        'synopsis' => 'City clerk Charles Pooter records the small triumphs and endless humiliations of suburban life in his painfully earnest diary. Grossmith\'s deadpan satire of Victorian respectability is a cornerstone of English comic fiction.',
    ],
];

$HW_PD_ALL_BOOKS = array_merge($HW_PD_BOOKS, $HW_PD_BOOKS_MORE);

/* ═══════════════════════════════════════════════════════════════════
   HELPERS
   ═══════════════════════════════════════════════════════════════════ */

if (!defined('HW_PD_NUMWORDS')) {
    define('HW_PD_NUMWORDS', 'one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety|hundred');
}

function hw_pd_log($msg) {
    fwrite(STDERR, $msg . "\n");
}

function hw_pd_download($url, $timeout = 90) {
    if (!function_exists('curl_init')) {
        return false;
    }
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_USERAGENT      => 'HearthWrite-PublicDomain-Importer/1.0',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $data = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300 && is_string($data) && $data !== '') {
        return $data;
    }
    return false;
}

/**
 * Convert Gutenberg wrapped plain text into HTML paragraphs.
 */
function hw_pd_text_to_html($text) {
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $paras = preg_split('/\n\s*\n/', trim($text));
    $out = [];
    foreach ((array) $paras as $p) {
        $p = trim((string) preg_replace('/\s*\n\s*/', ' ', (string) $p));
        if ($p === '') {
            continue;
        }
        $out[] = '<p>' . esc_html($p) . '</p>';
    }
    return implode("\n", $out);
}

function hw_pd_word_count($text) {
    $text = trim(wp_strip_all_tags((string) $text));
    if ($text === '') {
        return 0;
    }
    return str_word_count($text);
}

/**
 * Split Gutenberg body text into chapters.
 *
 * @return array{chapters:list<array{title:string,content:string,word_count:int}>, warnings:list<string>}
 */
function hw_pd_split_gutenberg($raw, $expected_title = '', $author_name = '') {
    $raw = str_replace(["\r\n", "\r"], "\n", (string) $raw);

    // Trim to between the Project Gutenberg START / END markers.
    if (preg_match('/\*\*\*\s*START OF (?:THE|THIS) PROJECT GUTENBERG EBOOK[^*]*\*\*\*/i', $raw, $m, PREG_OFFSET_CAPTURE)) {
        $raw = substr($raw, $m[0][1] + strlen($m[0][0]));
    }
    if (preg_match('/\*\*\*\s*END OF (?:THE|THIS) PROJECT GUTENBERG EBOOK[^*]*\*\*\*/i', $raw, $m, PREG_OFFSET_CAPTURE)) {
        $raw = substr($raw, 0, $m[0][1]);
    }

    // Strip scan-page markers ("0349m", "20009m") and illustration placeholders.
    $raw = preg_replace('/^\s*\d{3,6}m\s*$/m', '', $raw);
    $raw = preg_replace('/^\s*\[Illustration[^\]]*\]\s*$/m', '', $raw);

    $lines = explode("\n", $raw);
    $n = count($lines);
    $title_norm = strtolower(trim((string) $expected_title));
    $norm = static function ($s) { return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $s)); };
    $author_norm = $norm($author_name);

    // Candidate headings with a kind tag: [line_index, title, kind].
    $cands = [];

    // Pass 1: word-prefixed + named + roman-title + section headings.
    // (No short length cap — long chapter/volume titles are legitimate; a cap here
    //  silently dropped long TOC lines and created phantom chapters.)
    for ($i = 0; $i < $n; $i++) {
        $t = trim($lines[$i]);
        if ($t === '' || mb_strlen($t) > 200) continue;
        if (hw_pd_is_word_heading($t)) $cands[] = [$i, $t, 'word'];
        elseif (hw_pd_is_named_heading($t)) $cands[] = [$i, $t, 'named'];
        elseif (hw_pd_is_roman_title_heading($t)) $cands[] = [$i, $t, 'roman_title'];
        elseif (hw_pd_is_section_heading($t)) $cands[] = [$i, $t, 'section'];
    }

    // Pass 2: standalone roman/arabic numerals — sequence only (>= 3).
    // Skip when the book already uses "I. TITLE" story headings (collections):
    // a bare "I."/"II." there is an internal section marker, not a chapter.
    // Count only roman-title headings that start real text. A table of contents
    // lists "I. TITLE" lines back to back; those must not hide a body that uses a
    // bare "I." numeral line (Moreau, War of the Worlds, Treasure Island).
    $roman_title_count = 0;
    $cand_count = count($cands);
    foreach ($cands as $ci => $c) {
        if ($c[2] !== 'roman_title') continue;
        $s = $c[0] + 1;
        $e = ($ci + 1 < $cand_count) ? $cands[$ci + 1][0] : $n;
        if (hw_pd_word_count(implode("\n", array_slice($lines, $s, max(0, $e - $s)))) >= 80) $roman_title_count++;
    }
    if ($roman_title_count < 3) {
        $numerals = [];
        for ($i = 0; $i < $n; $i++) {
            $t = trim($lines[$i]);
            if (preg_match('/^(?:[IVXLCDM]{1,7}|\d{1,3})\.?$/', $t)) $numerals[] = [$i, $t];
        }
        if (count($numerals) >= 3) {
            $have = [];
            foreach ($cands as $c) $have[$c[0]] = true;
            foreach ($numerals as $nm) {
                if (!isset($have[$nm[0]])) $cands[] = [$nm[0], $nm[1], 'numeral'];
            }
        }
    }

    // Pass 3: all-caps title lines appearing >= 2 times (TOC + body).
    $caps = [];
    for ($i = 0; $i < $n; $i++) {
        $t = trim($lines[$i]);
        if (mb_strlen($t) < 5 || mb_strlen($t) > 45) continue;
        if (preg_match('/[a-z]/', $t)) continue;
        if (!preg_match('/[A-Z]/', $t)) continue;
        if (preg_match('/[,;]$/', $t)) continue;          // salutation "MY DEAR HOLMES,"
        if (preg_match('/^[A-Z]\.\s*[A-Z]\.?$/', $t)) continue; // initials "J. T."
        if (hw_pd_is_boilerplate($t)) continue;
        if ($title_norm !== '' && strtolower(trim($t, " .")) === $title_norm) continue;
        if ($author_norm !== '' && $norm($t) === $author_norm) continue; // author credit
        $caps[$t][] = $i;
    }
    if (!empty($caps)) {
        $have = [];
        foreach ($cands as $c) $have[$c[0]] = true;
        foreach ($caps as $cap_title => $idxs) {
            if (count($idxs) >= 2) {
                foreach ($idxs as $i) {
                    if (!isset($have[$i])) $cands[] = [$i, $cap_title, 'caps'];
                }
            }
        }
    }

    // Pass 4 (only when nothing else matched): use the book's own Contents list.
    // Some books (e.g. The Jungle Book) title each story in plain mixed case with
    // no "Chapter" word, so the passes above find nothing. Each Contents entry
    // that later appears again as a standalone line becomes a heading.
    if (empty($cands)) {
        $cands = hw_pd_contents_headings($lines);
    }

    usort($cands, static function ($a, $b) { return $a[0] <=> $b[0]; });

    // Drop a 'named' heading that immediately follows a numeral/word heading (it is a subtitle).
    $filtered = [];
    $prev = null;
    foreach ($cands as $c) {
        if ($c[2] === 'named' && $prev !== null && in_array($prev[2], ['numeral', 'word'], true) && ($c[0] - $prev[0]) <= 2) {
            continue;
        }
        $filtered[] = $c;
        $prev = $c;
    }
    $cands = $filtered;
    $headings = $cands; // [line_index, title, kind]
    $hcount = count($headings);

    // No headings at all → single chapter fallback.
    if ($hcount === 0) {
        $body = implode("\n", $lines);
        $body = trim(preg_replace('/^[ \t]*(?:Title:|Author:|Release date:|Language:|Character set encoding:).*$/mi', '', $body));
        if (hw_pd_word_count($body) < 40) {
            return ['chapters' => [], 'warnings' => ['no headings and too little text']];
        }
        return [
            'chapters' => [[
                'title' => 'Chapter 1',
                'content' => hw_pd_text_to_html($body),
                'word_count' => hw_pd_word_count($body),
            ]],
            'warnings' => ['no chapter headings — imported as a single chapter'],
        ];
    }

    // First heading with a real chapter-sized body (skips title page / TOC entries,
    // whose "body" is just the next TOC line). Higher threshold avoids phantom
    // chapters when a TOC line was missed and its neighbour accumulated two titles.
    $start_idx = null;
    for ($k = 0; $k < $hcount; $k++) {
        $s = $headings[$k][0] + 1;
        $e = ($k + 1 < $hcount) ? $headings[$k + 1][0] : $n;
        if (hw_pd_word_count(implode("\n", array_slice($lines, $s, max(0, $e - $s)))) >= 80) { $start_idx = $k; break; }
    }
    if ($start_idx === null) $start_idx = 0;
    // Keep a "BOOK ONE" / "PART ONE" divider sitting just above the first chapter,
    // so chapter 1 carries its Book/Part like the later ones do.
    if ($start_idx > 0
        && hw_pd_is_divider_heading($headings[$start_idx - 1][1])
        && ($headings[$start_idx][0] - $headings[$start_idx - 1][0]) <= 12) {
        $start_idx--;
    }

    $chapters = [];
    $warnings = [];
    $part_prefix = '';
    $prepend_lines = []; // content accumulated under volume/part/book dividers
    for ($k = $start_idx; $k < $hcount; $k++) {
        $heading_line = $headings[$k][0];
        $heading_text = $headings[$k][1];

        $body_start = $heading_line + 1;
        $body_end = ($k + 1 < $hcount) ? $headings[$k + 1][0] : $n;
        $body_lines = array_slice($lines, $body_start, max(0, $body_end - $body_start));
        while (!empty($body_lines) && trim($body_lines[0]) === '') {
            array_shift($body_lines);
        }

        // Volume / part / book / period dividers become a prefix on the next
        // chapter (their short interstitial text is carried forward, never a
        // standalone empty chapter).
        if (hw_pd_is_divider_heading($heading_text)) {
            $part_prefix = hw_pd_clean_divider($heading_text);
            $prepend_lines = array_merge($prepend_lines, $body_lines);
            continue;
        }

        $title = $heading_text;
        $sub = hw_pd_extract_subtitle($body_lines, $title_norm);
        if ($sub['title'] !== '') {
            $title = $title . ' — ' . $sub['title'];
            $body_lines = $sub['rest'];
        }
        if ($part_prefix !== '') {
            $title = $part_prefix . ' — ' . $title;
            $part_prefix = '';
        }
        if (!empty($prepend_lines)) {
            $body_lines = array_merge($prepend_lines, $body_lines);
            $prepend_lines = [];
        }

        $body = trim(implode("\n", $body_lines));
        if ($body === '') continue;
        $wc = hw_pd_word_count($body);
        if ($wc === 0) continue;
        $chapters[] = [
            'title'      => $title,
            'content'    => hw_pd_text_to_html($body),
            'word_count' => $wc,
        ];
    }

    // Post-filter: a leading out-of-order roman numeral is front matter
    // (e.g. Gatsby "IX" stub before "I", or a prologue labelled "XXIV").
    if (count($chapters) >= 2) {
        $t1 = preg_replace('/\s*[—\-–].*$/', '', $chapters[0]['title']);
        $t2 = preg_replace('/\s*[—\-–].*$/', '', $chapters[1]['title']);
        $r1 = hw_pd_roman_to_int($t1);
        $r2 = hw_pd_roman_to_int($t2);
        if ($r1 > 1 && $r2 === 1) {
            if ($chapters[0]['word_count'] < 1000) {
                array_shift($chapters);
            } else {
                $chapters[0]['title'] = 'Prologue';
            }
        }
    }

    // Repair a single misprinted chapter numeral (Treasure Island's source prints
    // "XXVII" between XVI and XVIII): only when both neighbours agree.
    $cc = count($chapters);
    for ($k = 1; $k + 1 < $cc; $k++) {
        $prev = hw_pd_lead_roman($chapters[$k - 1]['title']);
        $cur = hw_pd_lead_roman($chapters[$k]['title']);
        $next = hw_pd_lead_roman($chapters[$k + 1]['title']);
        if (!$prev || !$cur || !$next) continue;
        if ($next['n'] === $prev['n'] + 2 && $cur['n'] !== $prev['n'] + 1) {
            $chapters[$k]['title'] = $cur['before'] . hw_pd_int_to_roman($prev['n'] + 1) . $cur['after'];
        }
    }

    if (empty($chapters)) {
        $warnings[] = 'headings found but no chapter content could be extracted';
    }

    return ['chapters' => $chapters, 'warnings' => $warnings];
}

/**
 * Leading chapter numeral of a built title ("XVI — ...", "Part Four — XVI — ...").
 * Returns ['before', 'n', 'after'] or null.
 */
function hw_pd_lead_roman($title) {
    if (!preg_match('/^((?:[A-Z][a-z]+ [A-Za-z]+ — )?)([IVXLC]{1,7})(\.?(?:\s+—.*)?)$/u', (string) $title, $m)) return null;
    $n = hw_pd_roman_to_int($m[2]);
    if ($n < 1) return null;
    return ['before' => $m[1], 'n' => $n, 'after' => $m[3]];
}

function hw_pd_int_to_roman($n) {
    $map = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
    $out = '';
    foreach ($map as $r => $v) { while ($n >= $v) { $out .= $r; $n -= $v; } }
    return $out;
}

/**
 * Headings taken from a "Contents" list: each entry that reappears later as a
 * standalone line (blank line before and after) marks the start of a section.
 * Returns [] unless at least 3 entries are found, so it cannot invent a split.
 */
function hw_pd_contents_headings(array $lines) {
    $n = count($lines);
    $toc_at = null;
    for ($i = 0; $i < $n; $i++) {
        if (preg_match('/^\s*(?:table of\s+)?contents\.?\s*$/i', $lines[$i])) { $toc_at = $i; break; }
    }
    if ($toc_at === null) return [];

    // Collect entries until the first run of 2+ blank lines after the list starts.
    $entries = [];
    $blank = 0;
    $end = $toc_at;
    for ($i = $toc_at + 1; $i < $n; $i++) {
        $t = trim($lines[$i]);
        if ($t === '') {
            $blank++;
            if ($blank >= 2 && !empty($entries)) { $end = $i; break; }
            continue;
        }
        $blank = 0;
        if (mb_strlen($t) > 80) return []; // prose, not a list
        $entries[] = $t;
        $end = $i;
        if (count($entries) > 200) return [];
    }
    if (count($entries) < 3) return [];

    $found = [];
    $from = $end + 1;
    foreach ($entries as $entry) {
        for ($i = $from; $i < $n; $i++) {
            if (trim($lines[$i]) !== $entry) continue;
            $before = ($i === 0) || trim($lines[$i - 1]) === '';
            $after = ($i + 1 >= $n) || trim($lines[$i + 1]) === '';
            if (!$before || !$after) continue;
            $found[] = [$i, $entry, 'contents'];
            $from = $i + 1;
            break;
        }
    }
    return count($found) >= 3 ? $found : [];
}

/**
 * "II. THE RED-HEADED LEAGUE" — roman numeral + all-caps title (story collections
 * whose entries are not prefixed with CHAPTER/ADVENTURE). Title is any non-empty
 * suffix with no lowercase, so curly quotes / dashes never break the match.
 */
function hw_pd_is_roman_title_heading($t) {
    $t = (string) $t;
    if (!preg_match('/^[IVXLCDM]{1,7}\.\s+(\S.{2,})$/', $t, $m)) return false;
    return !preg_match('/[a-z]/', $m[1]);
}

/**
 * "§ 1 Of the Nature of Flatland" — section-sign prefixed section heading.
 */
function hw_pd_is_section_heading($t) {
    return (bool) preg_match('/^§\s*\d{1,2}\.?\s+[A-Z]/u', (string) $t);
}

/**
 * Structural dividers (volume / part / book / period) that group chapters into
 * arcs rather than acting as chapter content themselves.
 */
function hw_pd_is_divider_heading($t) {
    $t = trim((string) $t);
    if (preg_match('/^(?:volume|vol\.?|part|book|period|epoch|section)\b/i', $t)) return true;
    if (preg_match('/^(?:first|second|third|fourth|fifth|sixth|seventh|eighth|ninth|tenth)\s+(?:period|part|epoch|volume|book|section)\b/i', $t)) return true;
    return false;
}

function hw_pd_clean_divider($t) {
    $t = trim((string) $t);
    $t = preg_replace('/\s*[—\-–].*$/', '', $t); // drop trailing subtitle
    $t = preg_replace('/\s+/', ' ', $t);
    return ucwords(strtolower($t));
}

if (!function_exists('hw_pd_is_word_heading')) {
    function hw_pd_is_word_heading($t) {
        return (bool) preg_match('/^(?:chapter|chapt\.?|chap\.?|stave|part|book|act|scene|letter|adventure|volume|vol\.?|canto)\s+(?:\d+|[IVXLCDM]+|' . HW_PD_NUMWORDS . ')\b/i', (string) $t);
    }
}
if (!function_exists('hw_pd_is_named_heading')) {
    function hw_pd_is_named_heading($t) {
        if (!preg_match('/^[A-Z]/', (string) $t)) return false;
        if (mb_strlen((string) $t) > 45) return false;
        return (bool) preg_match('/^(?:prologue|epilogue|introduction|preface|afterword|foreword|interlude|dedication|appendix|acknowledgements?)\b/i', (string) $t);
    }
}
if (!function_exists('hw_pd_is_boilerplate')) {
    function hw_pd_is_boilerplate($t) {
        return (bool) preg_match('/^(?:the end|end of|finis|contents|by\s+|illustrations?|notes?|footnotes?|index|glossary|bibliography|transcriber|transcribers?|title\s*:|author\s*:|release\s*date|language\s*:|character\s*set)/i', (string) $t);
    }
}
if (!function_exists('hw_pd_is_title_line')) {
    /**
     * Is this a chapter-title line (as opposed to the start of prose)?
     * True for all-caps titles ("IN WHICH PHILEAS FOGG…") and title-case titles
     * ("The Goblins in the King's House"). False for sentence-case prose, which
     * is lowercase-dominant after the first word and usually ends in a period.
     */
    function hw_pd_is_title_line($line) {
        $line = trim((string) $line);
        if ($line === '' || mb_strlen($line) > 90) return false;
        if (preg_match('/^\[/', $line)) return false; // "[Illustration ...]" markers
        if (preg_match('/^(?:chapter|ch\.?|part|act|book|volume|vol\.?|scene|episode|prologue|epilogue|stave|letter|adventure|canto)\b/i', $line)) return false;
        if (preg_match('/^(?:\*{3,}|-{3,}|_{3,}|={3,})/', $line)) return false;
        // Column-aligned TOC/list entry: "I  IS IT A GHOST?" / "II  THE NEW MARGARITA"
        // (numeral + wide gap). A first-person title ("I Talk with a Tempter") uses
        // a single space and is left alone.
        if (preg_match('/^(?:[IVXLCDM]{1,7}|\d{1,3})\s{2,}\S/', $line)) return false;
        // Fully-quoted line immediately after a heading is a title/epigraph,
        // even when its casing is unusual ("I was the Flail of the Lord").
        if (preg_match('/^["\x{201C}\x{2018}\x{00AB}]/u', $line) && preg_match('/["\x{201D}\x{2019}\x{00BB}][.?!]?$/u', $line)) return true;

        $words = preg_split('/\s+/', $line) ?: [];
        $upper = 0; $lower = 0; $total = 0;
        foreach ($words as $w) {
            $w = ltrim($w, "\"'“”‘’([{«");
            if ($w === '') continue;
            $total++;
            if (preg_match('/^[A-Z0-9]/', $w)) $upper++;
            elseif (preg_match('/^[a-z]/', $w)) $lower++;
        }
        if ($total === 0 || $upper === 0) return false;
        if ($lower === 0) return true;                 // all-caps title (may end with punctuation)
        // Long line reads as prose, unless it is a "Narrative Continued by the
        // Doctor: End of the First Day's Fighting" style title (colon, title case).
        if ($total > 10 && !($total <= 14 && strpos($line, ':') !== false && $upper > $lower)) return false;
        if ($upper < $lower) return false;             // sentence case → prose
        if (preg_match('/\.\s*$/', $line)) return false; // ends in a full stop → prose
        return true;
    }
}

if (!function_exists('hw_pd_extract_subtitle')) {
    /**
     * Pull a chapter subtitle block off the front of body lines. The block is
     * one or more consecutive title-like lines (all-caps titles often wrap to a
     * second line); it ends at a blank line or at the first prose line.
     *
     * @param array<int,string> $body_lines lines after the heading (leading blanks already stripped)
     * @param string $book_title_norm normalized book title (to avoid merging the book title itself)
     * @return array{title:string,rest:array<int,string>}
     */
    function hw_pd_extract_subtitle(array $body_lines, $book_title_norm = '') {
        $parts = [];
        $idx = 0;
        $n = count($body_lines);
        while ($idx < $n && count($parts) < 4) {
            $line = trim((string) $body_lines[$idx]);
            if ($line === '') break;
            if (!hw_pd_is_title_line($line)) break;
            $parts[] = $line;
            $idx++;
        }
        if (empty($parts)) {
            return ['title' => '', 'rest' => $body_lines];
        }
        $title = trim(implode(' ', $parts));
        // Don't merge the book's own title line (e.g. collection title pages).
        $norm = static function ($s) { return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $s)); };
        if ($book_title_norm !== '' && $norm($title) === $book_title_norm) {
            return ['title' => '', 'rest' => $body_lines];
        }
        $rest = array_slice($body_lines, $idx);
        while (!empty($rest) && trim($rest[0]) === '') {
            array_shift($rest);
        }
        return ['title' => $title, 'rest' => $rest];
    }
}
if (!function_exists('hw_pd_roman_to_int')) {
    function hw_pd_roman_to_int($s) {
        $s = strtoupper(trim((string) $s));
        if ($s === '' || !preg_match('/^[IVXLCDM]+\.?$/', $s)) return 0;
        $s = rtrim($s, '.');
        $map = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100, 'D' => 500, 'M' => 1000];
        $val = 0; $prev = 0;
        for ($i = strlen($s) - 1; $i >= 0; $i--) {
            $cur = $map[$s[$i]] ?? 0;
            if ($cur === 0) return 0;
            if ($cur < $prev) $val -= $cur; else { $val += $cur; $prev = $cur; }
        }
        return $val;
    }
}

/**
 * Get-or-create a WP user for an author (attribution only).
 */
function hw_pd_author_user($author_name) {
    static $cache = [];
    $slug = sanitize_title($author_name);
    if ($slug === '') {
        $slug = 'public-domain';
    }
    if (isset($cache[$slug])) {
        return $cache[$slug];
    }
    $existing = username_exists($slug);
    if ($existing) {
        hw_pd_author_user_backdate((int) $existing);
        // Only re-tag accounts this importer made (or already tagged) so a
        // real member who happens to own the slug is never locked out.
        $existing_user = get_userdata((int) $existing);
        $looks_imported = $existing_user && (
            (function_exists('hw_account_email_is_imported_author_domain')
                && hw_account_email_is_imported_author_domain($existing_user->user_email))
            || substr(strtolower((string) $existing_user->user_email), -strlen('@publicdomain.local')) === '@publicdomain.local'
            || (string) get_user_meta((int) $existing, 'hw_author_kind', true) === 'imported'
        );
        if ($looks_imported) {
            hw_pd_mark_imported_author((int) $existing);
        } else {
            hw_pd_log('  ! author username ' . $slug . ' belongs to a non-imported account; attributing without re-tagging.');
        }
        $cache[$slug] = (int) $existing;
        return $cache[$slug];
    }
    $uid = wp_insert_user([
        'user_login'   => $slug,
        'user_pass'    => wp_generate_password(24, true, true),
        'user_email'   => $slug . '@publicdomain.local',
        'display_name' => $author_name,
        'nickname'     => $author_name,
        'role'         => 'subscriber',
    ]);
    if (is_wp_error($uid)) {
        hw_pd_log('  ! could not create author user ' . $author_name . ': ' . $uid->get_error_message());
        $cache[$slug] = 0;
        return 0;
    }
    hw_pd_author_user_backdate((int) $uid);
    hw_pd_mark_imported_author((int) $uid);
    $cache[$slug] = (int) $uid;
    return (int) $uid;
}

/**
 * Tag an attribution account as imported (meta hw_author_kind=imported,
 * hw_imported_source=gutenberg, capability-less hw_imported_author role) so it
 * is hidden from member lists and can never sign in. Never changes password,
 * display name, or post_author.
 */
function hw_pd_mark_imported_author($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return;
    }
    if (function_exists('hw_account_mark_imported_author')) {
        hw_account_mark_imported_author($user_id, 'gutenberg');
        return;
    }
    // Theme helper unavailable: write the same markers directly.
    $user = get_userdata($user_id);
    if (!$user || user_can($user, 'manage_options') || user_can($user, 'edit_others_posts')) {
        return;
    }
    update_user_meta($user_id, 'hw_author_kind', 'imported');
    update_user_meta($user_id, 'hw_imported_source', 'gutenberg');
    if (!get_role('hw_imported_author')) {
        add_role('hw_imported_author', 'Imported author (attribution only)', []);
    }
    $user->set_role('hw_imported_author');
}

/**
 * Backdate an attribution account so the platform's young-account discovery
 * delay does not suppress these historical public-domain authors (they are not
 * imports under hw_story_is_import(), so a brand-new account would otherwise
 * keep their books off every discovery shelf for HW_STORY_TRUST_NEW_ACCOUNT_HOURS).
 */
function hw_pd_author_user_backdate($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return;
    }
    global $wpdb;
    $wpdb->update(
        $wpdb->users,
        ['user_registered' => '2024-01-01 00:00:00'],
        ['ID' => $user_id]
    );
}

/**
 * Resolve genre names → term IDs (cached).
 */
function hw_pd_genre_ids() {
    static $map = null;
    if ($map === null) {
        $map = [];
        if (taxonomy_exists('genre')) {
            $terms = get_terms(['taxonomy' => 'genre', 'hide_empty' => false]);
            if (!is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $map[$term->name] = (int) $term->term_id;
                }
            }
        }
    }
    return $map;
}

function hw_pd_story_status_term_id($slug) {
    if (!taxonomy_exists('story_status')) {
        return 0;
    }
    $term = term_exists($slug, 'story_status');
    if ($term) {
        return (int) (is_array($term) ? $term['term_id'] : $term);
    }
    $created = wp_insert_term(ucfirst($slug), 'story_status', ['slug' => $slug]);
    if (is_wp_error($created)) {
        return 0;
    }
    return (int) $created['term_id'];
}

function hw_pd_story_category_term_id($slug) {
    if (!taxonomy_exists('story_category')) {
        return 0;
    }
    $term = term_exists($slug, 'story_category');
    if ($term) {
        return (int) (is_array($term) ? $term['term_id'] : $term);
    }
    return 0;
}

/**
 * Assign Hearthwrite story_tag terms (get-or-create by name). The
 * created_story_tag hook (HearthWriteDiscoveryTaxonomy) classifies each tag
 * into its category (trope/setting/protagonist/theme/tone/narrative_style).
 *
 * @return int number of tags assigned
 */
function hw_pd_assign_tags($story_id, array $tag_names) {
    if (empty($tag_names) || !taxonomy_exists('story_tag')) {
        return 0;
    }
    $ids = [];
    foreach ($tag_names as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }
        $slug = function_exists('hw_story_tag_normalize_slug')
            ? hw_story_tag_normalize_slug($name)
            : sanitize_title($name);
        $term = term_exists($name, 'story_tag');
        if (!$term) {
            $term = term_exists($slug, 'story_tag');
        }
        if ($term) {
            $ids[] = (int) (is_array($term) ? $term['term_id'] : $term);
            continue;
        }
        $ins = wp_insert_term($name, 'story_tag', ['slug' => $slug]);
        if (is_wp_error($ins)) {
            continue;
        }
        $ids[] = (int) $ins['term_id'];
    }
    if (!empty($ids)) {
        wp_set_object_terms($story_id, $ids, 'story_tag', false);
    }
    return count($ids);
}

function hw_pd_attach_cover($story_id, $gutenberg_id, $title) {
    $url = 'https://www.gutenberg.org/cache/epub/' . $gutenberg_id . '/pg' . $gutenberg_id . '.cover.medium.jpg';
    $bytes = hw_pd_download($url, 60);
    if ($bytes === false || strlen($bytes) < 1000) {
        return 0;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'hwpd_cover_');
    if (!$tmp) {
        return 0;
    }
    file_put_contents($tmp, $bytes);

    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';

    $file_array = [
        'name'     => 'pg' . $gutenberg_id . '-cover.jpg',
        'tmp_name' => $tmp,
    ];
    $attach_id = media_handle_sideload($file_array, (int) $story_id, $title);
    @unlink($tmp);
    if (is_wp_error($attach_id)) {
        return 0;
    }
    set_post_thumbnail((int) $story_id, (int) $attach_id);
    // Stamp _hw_pg_auto_cover so Room shelves can omit Gutenberg geometric autos.
    if (function_exists('hw_attachment_is_pg_auto_cover')) {
        hw_attachment_is_pg_auto_cover((int) $attach_id);
    }
    return (int) $attach_id;
}

/* ═══════════════════════════════════════════════════════════════════
   IMPORT
   ═══════════════════════════════════════════════════════════════════ */

function hw_pd_import_book(array $book, $dry_run = false, $replace = false) {
    $gid = (int) $book['id'];

    // Skip if already imported (idempotent), unless this book is being replaced.
    $replace_ids = [];
    if (!$dry_run) {
        $existing = hw_pd_find_imported_story_ids($gid);
        if (!empty($existing)) {
            if (!$replace) {
                return ['status' => 'skipped', 'reason' => 'already imported (story ' . $existing[0] . ')'];
            }
            $replace_ids = $existing;
        }
    }

    // Download text.
    $urls = [
        'https://www.gutenberg.org/cache/epub/' . $gid . '/pg' . $gid . '.txt',
        'https://www.gutenberg.org/files/' . $gid . '/' . $gid . '-0.txt',
        'https://www.gutenberg.org/files/' . $gid . '/' . $gid . '.txt',
    ];
    $raw = false;
    foreach ($urls as $u) {
        $raw = hw_pd_download($u, 120);
        if ($raw !== false) {
            break;
        }
    }
    if ($raw === false) {
        return ['status' => 'failed', 'reason' => 'could not download text'];
    }

    // Sanity check the title against the header.
    if (preg_match('/^Title:\s*(.+)$/mi', $raw, $tm)) {
        $header_title = trim($tm[1]);
        // Fuzzy compare (first 40 chars, alnum only).
        $norm = static function ($s) {
            $s = strtolower((string) $s);
            $s = preg_replace('/[^a-z0-9]+/', '', $s);
            return substr($s, 0, 40);
        };
        if ($norm($header_title) !== $norm($book['title']) && strpos($norm($book['title']), $norm($header_title)) === false && strpos($norm($header_title), $norm($book['title'])) === false) {
            return ['status' => 'failed', 'reason' => 'title mismatch (header="' . $header_title . '")'];
        }
    }

    $split = hw_pd_split_gutenberg($raw, $book['title'], $book['author']);
    $chapters = $split['chapters'];
    if (empty($chapters)) {
        return ['status' => 'failed', 'reason' => 'no chapters parsed: ' . implode('; ', $split['warnings'])];
    }

    if ($dry_run) {
        return [
            'status'      => 'dry',
            'chapters'    => count($chapters),
            'words'       => array_sum(array_column($chapters, 'word_count')),
            'first'       => $chapters[0]['title'],
            'warnings'    => $split['warnings'],
        ];
    }

    // Replace: the new text parsed fine, so only now remove the old copy of this book.
    $replaced = 0;
    foreach ($replace_ids as $old_sid) {
        if (hw_pd_delete_story((int) $old_sid)) {
            $replaced++;
        }
    }

    // Author user.
    $author_uid = hw_pd_author_user($book['author']);
    if ($author_uid <= 0) {
        $author_uid = 1; // fall back to admin
    }

    // Story post.
    $story_date = $book['year'] . '-01-01 00:00:00';
    $story_id = wp_insert_post([
        'post_type'    => 'story',
        'post_status'  => 'publish',
        'post_title'   => $book['title'],
        'post_content' => '',
        'post_excerpt' => $book['synopsis'],
        'post_author'  => $author_uid,
        'post_date'    => $story_date,
    ], true);
    if (is_wp_error($story_id) || !$story_id) {
        return ['status' => 'failed', 'reason' => 'could not create story'];
    }
    $story_id = (int) $story_id;

    // Editorial meta.
    update_post_meta($story_id, 'hw_story_synopsis', (string) $book['synopsis']);
    update_post_meta($story_id, 'hw_story_pitch', (string) $book['synopsis']);
    update_post_meta($story_id, 'hw_story_content_rating', (string) $book['rating']);
    update_post_meta($story_id, 'story_status', 'completed');
    update_post_meta($story_id, 'hw_story_language', 'english');
    update_post_meta($story_id, 'hw_story_original_language', 'english');
    update_post_meta($story_id, 'hw_create_story_mode', 'fresh');
    if (!empty($book['short'])) {
        update_post_meta($story_id, 'hw_story_is_short_story', '1');
    }
    // Provenance (custom, non-import meta so no ownership gate applies).
    update_post_meta($story_id, 'hw_pd_gutenberg_id', (string) $gid);
    update_post_meta($story_id, 'hw_pd_source_url', 'https://www.gutenberg.org/ebooks/' . $gid);
    update_post_meta($story_id, 'hw_last_updated_ts', time());

    // Taxonomies.
    if (taxonomy_exists('genre')) {
        $gmap = hw_pd_genre_ids();
        $term_ids = [];
        foreach ($book['genres'] as $gname) {
            if (isset($gmap[$gname])) {
                $term_ids[] = $gmap[$gname];
            }
        }
        if (!empty($term_ids)) {
            wp_set_object_terms($story_id, $term_ids, 'genre', false);
        }
    }
    if (taxonomy_exists('story_status')) {
        $sid_term = hw_pd_story_status_term_id('completed');
        if ($sid_term) {
            wp_set_object_terms($story_id, [$sid_term], 'story_status', false);
        }
    }
    if (taxonomy_exists('story_category')) {
        $cat_slug = !empty($book['short']) ? 'short-story' : 'original';
        $cat_id = hw_pd_story_category_term_id($cat_slug);
        if ($cat_id) {
            wp_set_object_terms($story_id, [$cat_id], 'story_category', false);
        }
    }

    // Hearthwrite story tags (categorized) + the "Classics" provenance tag so
    // imported public-domain works are marked and can interleave in discovery.
    $pd_tag_names = (array) ($book['tags'] ?? []);
    $pd_tag_names[] = 'Classics';
    hw_pd_assign_tags($story_id, array_values(array_unique($pd_tag_names)));

    // Cover.
    $cover_id = hw_pd_attach_cover($story_id, $gid, $book['title']);
    $cover_note = $cover_id > 0 ? 'cover ok' : 'cover skipped';

    // Chapters.
    $chapter_ids = [];
    $num = 0;
    foreach ($chapters as $ch) {
        $num++;
        $ch_date = gmdate('Y-m-d H:i:s', strtotime($story_date) + ($num * 60));
        $cid = wp_insert_post([
            'post_type'    => 'chapter',
            'post_status'  => 'publish',
            'post_title'   => $ch['title'],
            'post_content' => $ch['content'],
            'post_author'  => $author_uid,
            'post_date'    => $ch_date,
        ], true);
        if (is_wp_error($cid) || !$cid) {
            continue;
        }
        $cid = (int) $cid;
        update_post_meta($cid, 'story', $story_id);
        update_post_meta($cid, 'chapter_number', $num);
        update_post_meta($cid, 'hw_chapter_word_count', (int) $ch['word_count']);
        $chapter_ids[] = $cid;
    }

    // Rebuild the chapter catalog (order by chapter_number, word count, latest/first).
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        hw_story_refresh_chapter_catalog($story_id);
    } else {
        update_post_meta($story_id, 'hw_story_chapter_ids', $chapter_ids);
        update_post_meta($story_id, 'hw_story_published_chapter_count', count($chapter_ids));
        update_post_meta($story_id, 'hw_story_word_count_cached', array_sum(array_column($chapters, 'word_count')));
    }
    // Pin first/latest explicitly: the catalog's "latest" scan uses Unix timestamps,
    // which are negative for pre-1970 publication dates and would resolve to 0.
    if (!empty($chapter_ids)) {
        update_post_meta($story_id, 'hw_first_chapter_id', $chapter_ids[0]);
        update_post_meta($story_id, 'hw_latest_chapter_id', $chapter_ids[count($chapter_ids) - 1]);
    }

    return [
        'status'   => $replaced > 0 ? 'replaced' : 'imported',
        'story_id' => $story_id,
        'chapters' => count($chapter_ids),
        'words'    => array_sum(array_column($chapters, 'word_count')),
        'author'   => $book['author'],
        'cover'    => $cover_note,
        'warnings' => $split['warnings'],
    ];
}

/**
 * Story IDs already imported for one Gutenberg book (any status, trash included).
 */
function hw_pd_find_imported_story_ids($gutenberg_id) {
    return array_map('intval', (array) get_posts([
        'post_type'   => 'story',
        'post_status' => ['publish', 'draft', 'private', 'pending', 'future', 'trash'],
        'meta_key'    => 'hw_pd_gutenberg_id',
        'meta_value'  => (string) (int) $gutenberg_id,
        'numberposts' => -1,
        'fields'      => 'ids',
    ]));
}

/**
 * Permanently delete one imported story with all of its chapters and its cover.
 * Chapters are found by their `story` meta and by the story's chapter list.
 */
function hw_pd_delete_story($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
        return false;
    }
    if ((string) get_post_meta($story_id, 'hw_pd_gutenberg_id', true) === '') {
        return false; // Never touch stories this importer did not create.
    }
    $thumb = (int) get_post_thumbnail_id($story_id);
    $chapter_ids = get_posts([
        'post_type'   => 'chapter',
        'post_status' => ['publish', 'draft', 'private', 'pending', 'future', 'trash', 'auto-draft'],
        'numberposts' => -1,
        'meta_key'    => 'story',
        'meta_value'  => (string) $story_id,
        'fields'      => 'ids',
    ]);
    $listed = get_post_meta($story_id, 'hw_story_chapter_ids', true);
    if (is_array($listed)) {
        foreach ($listed as $cid) {
            $cid = (int) $cid;
            if ($cid > 0 && get_post_type($cid) === 'chapter' && (int) get_post_meta($cid, 'story', true) === $story_id) {
                $chapter_ids[] = $cid;
            }
        }
    }
    foreach (array_unique(array_map('intval', (array) $chapter_ids)) as $cid) {
        wp_delete_post($cid, true);
    }
    wp_delete_post($story_id, true);
    if ($thumb > 0) {
        wp_delete_attachment($thumb, true);
    }
    return true;
}

/**
 * Delete imported public-domain stories (with chapters and covers).
 * With $only_ids, only those Gutenberg books; with none, every imported book.
 */
function hw_pd_delete_imported(array $only_ids = []) {
    $only_ids = array_values(array_filter(array_map('intval', $only_ids)));
    $stories = get_posts([
        'post_type'   => 'story',
        'post_status' => ['publish', 'draft', 'private', 'pending', 'future', 'trash'],
        'meta_key'    => 'hw_pd_gutenberg_id',
        'numberposts' => -1,
        'fields'      => 'ids',
    ]);
    $removed = 0;
    foreach ((array) $stories as $sid) {
        $gid = (int) get_post_meta((int) $sid, 'hw_pd_gutenberg_id', true);
        if (!empty($only_ids) && !in_array($gid, $only_ids, true)) {
            continue;
        }
        if (hw_pd_delete_story((int) $sid)) {
            $removed++;
        }
    }
    return $removed;
}

/* ═══════════════════════════════════════════════════════════════════
   MAIN
   ═══════════════════════════════════════════════════════════════════ */

$argv = isset($_SERVER['argv']) ? $_SERVER['argv'] : [];
$dry_run = in_array('--dry-run', $argv, true);
$reimport = in_array('--reimport', $argv, true);
$only_ids = [];
for ($ai = 0; $ai < count($argv); $ai++) {
    $a = $argv[$ai];
    $val = null;
    if ($a === '--only' && isset($argv[$ai + 1])) {
        $val = $argv[$ai + 1];
        $ai++;
    } elseif (strpos($a, '--only=') === 0) {
        $val = substr($a, 7);
    }
    if ($val !== null) {
        foreach (explode(',', $val) as $part) {
            $part = (int) trim($part);
            if ($part > 0) {
                $only_ids[] = $part;
            }
        }
    }
}

if ($reimport && !$dry_run) {
    hw_pd_log('Reimport: replacing ' . (empty($only_ids) ? 'every listed book' : 'only Gutenberg IDs ' . implode(',', $only_ids)) . ' (each one after its new text parses).');
}

hw_pd_log('HearthWrite public-domain import' . ($dry_run ? ' (DRY RUN)' : ''));
hw_pd_log('genre taxonomy: ' . (taxonomy_exists('genre') ? 'ok' : 'MISSING'));
hw_pd_log('story CPT: ' . (post_type_exists('story') ? 'ok' : 'MISSING'));
hw_pd_log('');

$summary = [];
foreach ($HW_PD_ALL_BOOKS as $book) {
    if (!empty($only_ids) && !in_array((int) $book['id'], $only_ids, true)) {
        continue;
    }
    $label = str_pad('[' . $book['id'] . '] ' . $book['title'], 60);
    $res = hw_pd_import_book($book, $dry_run, $reimport);
    $summary[] = array_merge(['id' => $book['id'], 'title' => $book['title']], $res);

    $line = $label . ' => ' . $res['status'];
    if (isset($res['chapters'])) {
        $line .= ' (' . $res['chapters'] . ' ch';
        if (isset($res['words'])) {
            $line .= ', ' . number_format($res['words']) . ' w';
        }
        $line .= ')';
    }
    if (!empty($res['reason'])) {
        $line .= ' — ' . $res['reason'];
    }
    if (isset($res['cover'])) {
        $line .= ' [' . $res['cover'] . ']';
    }
    if (!empty($res['warnings'])) {
        $line .= ' [warn: ' . implode(' | ', $res['warnings']) . ']';
    }
    hw_pd_log($line);
}

hw_pd_log('');
$counts = [];
foreach ($summary as $s) {
    $st = $s['status'];
    $counts[$st] = ($counts[$st] ?? 0) + 1;
}
$total_words = array_sum(array_map(static function ($s) { return (int) ($s['words'] ?? 0); }, $summary));
$total_chapters = array_sum(array_map(static function ($s) { return (int) ($s['chapters'] ?? 0); }, $summary));
hw_pd_log('SUMMARY: ' . implode(', ', array_map(static function ($k) use ($counts) { return $k . '=' . $counts[$k]; }, array_keys($counts))));
if (!$dry_run) {
    hw_pd_log('Total stories imported: ' . ($counts['imported'] ?? 0) . ', replaced: ' . ($counts['replaced'] ?? 0));
    hw_pd_log('Total chapters: ' . $total_chapters);
    hw_pd_log('Total words: ' . number_format($total_words));
}
hw_pd_log('Done.');
