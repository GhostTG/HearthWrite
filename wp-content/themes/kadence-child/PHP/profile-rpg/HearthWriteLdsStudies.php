<?php
/**
 * Gamification v4 Phase 3 — Literary Development System (LDS Craft Studies).
 *
 * Zero-staff verification ladder:
 * - Tier A: 15 self-verifying interactive literary Craft Drills (POV, Continuity,
 *   Line-Edit Revision, Dialogue & Subtext, Meter & Form) with deterministic grading
 *   and craft explanations.
 * - Tier B: Automated Story Manager Manuscript Proofs verified server-side from real
 *   published work & snapshot revisions (never raw word-count spam).
 *
 * Firewalls (gam_lds_firewall):
 * - Never reads marketplace payments/earnings/ratings or raw Solo Studio activity counts.
 * - Only the first passing attempt on a unique (study_slug, version) emits
 *   craft_study_pass (+25 lifetime XP) and verified hw_lds_evidence.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_LDS_DB_VERSION')) {
    define('HW_LDS_DB_VERSION', 1);
}

/* ============================================================
   TABLE HELPERS & SCHEMA INSTALLER
============================================================ */

if (!function_exists('hw_lds_studies_table')) {
    /**
     * @return mixed
     */
    function hw_lds_studies_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_lds_studies') : $wpdb->prefix . 'hw_lds_studies';
    }
}

if (!function_exists('hw_lds_attempts_table')) {
    /**
     * @return mixed
     */
    function hw_lds_attempts_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_lds_attempts') : $wpdb->prefix . 'hw_lds_attempts';
    }
}

if (!function_exists('hw_lds_evidence_table')) {
    /**
     * @return mixed
     */
    function hw_lds_evidence_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_lds_evidence') : $wpdb->prefix . 'hw_lds_evidence';
    }
}

if (!function_exists('hw_lds_install')) {
    /**
     * @return void
     */
    function hw_lds_install() {
        $ver = (int) get_option('hw_lds_db_version', 0);
        if ($ver >= HW_LDS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $studies = hw_lds_studies_table();
        $attempts = hw_lds_attempts_table();
        $evidence = hw_lds_evidence_table();

        dbDelta("CREATE TABLE {$studies} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(64) NOT NULL,
            family VARCHAR(48) NOT NULL,
            tier_class VARCHAR(24) NOT NULL DEFAULT 'tier_a',
            version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            title VARCHAR(160) NOT NULL,
            prompt_json LONGTEXT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_slug_ver (slug, version),
            KEY family_active (family, active)
        ) {$charset};");

        dbDelta("CREATE TABLE {$attempts} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            study_slug VARCHAR(64) NOT NULL,
            study_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            passed TINYINT(1) NOT NULL DEFAULT 0,
            score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            max_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            answers_json TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_study (user_id, study_slug, study_version),
            KEY user_passed (user_id, passed)
        ) {$charset};");

        dbDelta("CREATE TABLE {$evidence} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            family VARCHAR(48) NOT NULL,
            source_type VARCHAR(32) NOT NULL,
            source_ref VARCHAR(128) NOT NULL,
            study_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            verification_mode VARCHAR(32) NOT NULL DEFAULT 'automated_drill',
            is_public TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_src (user_id, source_type, source_ref),
            KEY user_family (user_id, family)
        ) {$charset};");

        update_option('hw_lds_db_version', HW_LDS_DB_VERSION, false);
    }
}

/* ============================================================
   15 HAND-CRAFTED TIER A LITERARY CRAFT DRILLS (PURE CATALOG)
============================================================ */

if (!function_exists('hw_lds_drill_catalog')) {
    /**
     * 15 deterministic, versioned Tier A Craft Studies across 5 LDS families.
     *
     * @return array<string, array{
     *   slug:string,family:string,version:int,title:string,
     *   pass_score:int,
     *   questions:list<array{id:string,excerpt:string,prompt:string,options:list<string>,correct:int,explanation:string}>
     * }>
     */
    function hw_lds_drill_catalog() {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $drills = [
            // ── 1. POV & Psychic Distance (lds_pov — Steady Lens) ──────────
            [
                'slug' => 'pov_head_hop_1',
                'family' => 'lds_pov',
                'version' => 1,
                'title' => 'Spotting the Head-Hop',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Mara set the ledger down, her palms damp. Across the desk, Julian silently cursed his brother for sending her here, though he kept his smile polite.',
                        'prompt' => 'Where does close-third POV break?',
                        'options' => [
                            'Mara setting the ledger down.',
                            'Julian silently cursing his brother inside his head.',
                            'Julian keeping his smile polite.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Mara is our anchor; she can observe Julian’s polite smile, not his unspoken interior curse.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Which revision preserves Mara’s close-third POV while keeping Julian’s resentment visible?',
                        'prompt' => 'Select the cleanest POV-disciplined revision:',
                        'options' => [
                            'Julian hated his brother for this, so his jaw tightened.',
                            'Julian’s jaw tightened beneath a polite smile; he slid the ledger an inch back toward her.',
                            'Julian wished Mara would leave before his temper slipped.',
                        ],
                        'correct' => 1,
                        'explanation' => 'External physical tells (jaw tightening, sliding the ledger back) show tension through Mara’s eyes without jumping heads.',
                    ],
                ],
            ],
            [
                'slug' => 'pov_filter_words_1',
                'family' => 'lds_pov',
                'version' => 1,
                'title' => 'Closing Psychic Distance',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Tomas heard the floorboards creak behind him and felt a cold draft touch his neck.',
                        'prompt' => 'Which rewrite removes filter words to pull the reader directly into deep POV?',
                        'options' => [
                            'Tomas realized he was hearing the floorboards creak and noticed a cold draft.',
                            'Floorboards creaked behind him; a cold draft grazed his neck.',
                            'He could hear the creaking floorboards while feeling cold air.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Cutting "heard" and "felt" removes the narrator’s glass pane between reader and sensation.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'She saw that the harbor lantern had gone dark and wondered if the ferry had already left.',
                        'prompt' => 'Which version deepens psychic distance without adding melodrama?',
                        'options' => [
                            'The harbor lantern was dark. Had the ferry already cast off?',
                            'She noticed the dark harbor lantern and thought about the ferry.',
                            'Looking at the dark lantern, she felt uncertain about the ferry.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Direct sensory statement + free indirect question ("Had the ferry already cast off?") anchors us right inside her perception.',
                    ],
                ],
            ],
            [
                'slug' => 'pov_unreliable_tell_1',
                'family' => 'lds_pov',
                'version' => 1,
                'title' => 'Anchoring Perspective Bias',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'A frugal, resentful narrator enters a wealthy cousin’s parlor.',
                        'prompt' => 'Which description reflects the narrator’s POV lens rather than a neutral camera?',
                        'options' => [
                            'The room had a velvet sofa, brass lamps, and oak bookshelves.',
                            'Three lamps burned at noon over velvet nobody seemed allowed to sit on.',
                            'It was a large, expensive room decorated in traditional style.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Noticing wasted electricity at noon and untouchable velvet characterizes the narrator through selection of detail.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Which rule best governs omniscient vs. close-third shifts inside a chapter?',
                        'prompt' => 'Choose the sound craft principle:',
                        'options' => [
                            'Switch heads mid-paragraph whenever another character has a funny thought.',
                            'Signal POV transitions cleanly at scene breaks so the reader’s anchor never blurs.',
                            'Avoid all character interiority so POV can never break.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Intentional scene breaks preserve reader orientation and emotional momentum.',
                    ],
                ],
            ],

            // ── 2. Continuity Detective (lds_continuity — Continuity Eye) ───
            [
                'slug' => 'cont_prop_track_1',
                'family' => 'lds_continuity',
                'version' => 1,
                'title' => 'Tracking Physical Props',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Ch. 1: "Nadia’s left arm hung in a plaster cast from the fall." Ch. 2 (next morning): "She braced both palms flat on the iron railing and leaned over the canal."',
                        'prompt' => 'What is the continuity contradiction?',
                        'options' => [
                            'The canal wasn’t mentioned in Chapter 1.',
                            'She braces both palms flat despite her left arm being in a plaster cast the day before.',
                            'Iron railings are too cold in the morning.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Physical injuries and carried props must constrain blocking until explicitly healed or set down.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Excerpt A: "He dropped the brass key down the storm grate." Excerpt B (ten minutes later): "He unlocked the cellar padlock with the brass key."',
                        'prompt' => 'Which fix resolves the continuity break cleanly?',
                        'options' => [
                            'Add a beat where he uses the spare iron key hidden under the rainwater barrel.',
                            'Ignore it because readers rarely notice keys.',
                            'Change the padlock to bronze.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Introducing a distinct spare key preserves the stakes of losing the brass key without breaking object permanence.',
                    ],
                ],
            ],
            [
                'slug' => 'cont_timeline_1',
                'family' => 'lds_continuity',
                'version' => 1,
                'title' => 'Timeline & Light Logic',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'At 11:30 PM, Devon stepped onto the porch. Long afternoon shadows stretched across the gravel drive.',
                        'prompt' => 'Identify the temporal contradiction:',
                        'options' => [
                            'Gravel drives don’t cast shadows.',
                            'Afternoon shadows cannot appear at 11:30 PM.',
                            'Porches shouldn’t face driveways.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Time-of-day anchors (clocks, light quality, meal times) must agree within a scene.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Monday morning: "The letter takes three days by rail." Tuesday noon: "She tore open his reply to Monday’s letter."',
                        'prompt' => 'What breaks the story’s internal travel math?',
                        'options' => [
                            'A round-trip rail exchange needs ~6 days, not 28 hours.',
                            'Letters are not delivered on Tuesdays.',
                            'She tore the envelope instead of using a knife.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Stated travel/communication times create a contract with the reader.',
                    ],
                ],
            ],
            [
                'slug' => 'cont_knowledge_1',
                'family' => 'lds_continuity',
                'version' => 1,
                'title' => 'Character Knowledge Boundaries',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Scene 1 (Elena alone): Elena discovers the forged signature in the attic. Scene 2 (before Elena tells anyone): Marcus says, "Since we know the signature is forged, let’s burn the deed."',
                        'prompt' => 'What is the narrative leak?',
                        'options' => [
                            'Marcus acts on secret knowledge Elena never shared with him.',
                            'Attics are cliché hiding places.',
                            'Burning a deed is dramatic.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Author knowledge is not character knowledge; every character can only act on what they witnessed or were told.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Which Story Manager habit best prevents knowledge leaks across long serials?',
                        'prompt' => 'Choose the strongest editorial workflow:',
                        'options' => [
                            'Track key reveals as Timeline events linked to the characters present in that chapter.',
                            'Avoid keeping secrets between characters.',
                            'Re-explain the entire plot at the start of every chapter.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Linking reveals to present characters lets you audit who knows what before drafting a confrontation.',
                    ],
                ],
            ],

            // ── 3. Line-Edit Razor (lds_revision — Line-Edit Razor) ─────────
            [
                'slug' => 'rev_throat_clear_1',
                'family' => 'lds_revision',
                'version' => 1,
                'title' => 'Cutting Throat-Clearing',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'She began to start walking slowly toward the heavy wooden door that was closed at the end of the hall.',
                        'prompt' => 'Which edit trims bloat while keeping full rhythm and meaning?',
                        'options' => [
                            'She started walking slowly toward the closed heavy wooden door at the hall’s end.',
                            'She walked toward the closed oak door at the end of the hall.',
                            'She moved slowly in the direction of the door.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Cutting "began to start" and replacing "heavy wooden" with specific "oak" tightens cadence and sharpens imagery.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'In order to make sure that the stove stayed lit, he proceeded to add more dry kindling.',
                        'prompt' => 'Select the razor-clean line edit:',
                        'options' => [
                            'To keep the stove lit, he fed it dry kindling.',
                            'In order to keep the stove lit, he added dry kindling to it.',
                            'He proceeded to feed dry kindling so the stove stayed lit.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Eliminating "in order to make sure that" and "proceeded to" cuts 18 words to 9 with a stronger verb ("fed").',
                    ],
                ],
            ],
            [
                'slug' => 'rev_redundancy_1',
                'family' => 'lds_revision',
                'version' => 1,
                'title' => 'Eliminating Double-Telling',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => '"Get out!" he shouted loudly, his voice full of intense anger.',
                        'prompt' => 'Which revision trusts the scene instead of double-telling?',
                        'options' => [
                            '"Get out!" he yelled angrily and loudly.',
                            '"Get out." He slammed the ledger shut.',
                            '"Get out!" he shouted, angry.',
                        ],
                        'correct' => 1,
                        'explanation' => 'The dialogue and concrete action beat carry the anger; "loudly" and "full of intense anger" dilute the impact.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'She nodded her head in silent agreement and shrugged her shoulders.',
                        'prompt' => 'Which edit removes anatomical redundancies?',
                        'options' => [
                            'She nodded and shrugged.',
                            'She nodded her head and shrugged her shoulders silently.',
                            'She gave a nod of her head in agreement.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Heads are what nod and shoulders are what shrug — naming them adds syllable drag without new information.',
                    ],
                ],
            ],
            [
                'slug' => 'rev_strong_verb_1',
                'family' => 'lds_revision',
                'version' => 1,
                'title' => 'Precision Over Adverb Stacking',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Rain fell very heavily onto the tin roof.',
                        'prompt' => 'Which rewrite replaces weak verb + adverb with one vivid verb?',
                        'options' => [
                            'Rain fell extremely hard onto the tin roof.',
                            'Rain hammered the tin roof.',
                            'Heavy rain was falling very loudly on the tin roof.',
                        ],
                        'correct' => 1,
                        'explanation' => '"Hammered" delivers both sound and force in a single active verb.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'He looked quickly at the clock and ran fast down the stairs.',
                        'prompt' => 'Select the tightest verb-driven revision:',
                        'options' => [
                            'He glanced at the clock and bolted down the stairs.',
                            'He quickly looked at the clock and rapidly ran down the stairs.',
                            'Looking fast at the clock, he hurried swiftly downstairs.',
                        ],
                        'correct' => 0,
                        'explanation' => '"Glanced" and "bolted" carry speed intrinsically, eliminating two adverbs.',
                    ],
                ],
            ],

            // ── 4. Dialogue & Subtext (lds_dialogue — Dialogue Ear) ─────────
            [
                'slug' => 'dial_subtext_1',
                'family' => 'lds_dialogue',
                'version' => 1,
                'title' => 'Subtext Over On-the-Nose Speech',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Context: Two estranged sisters meet at their father’s estate reading. Neither wants to admit she still resents the other.',
                        'prompt' => 'Which exchange carries the sharpest subtext?',
                        'options' => [
                            '"I still resent you for leaving ten years ago." "Well, I felt suffocated here!"',
                            '"You kept the orchard." "Somebody had to prune it while you were in Lisbon."',
                            '"We haven’t talked in a decade because we are angry at each other."',
                        ],
                        'correct' => 1,
                        'explanation' => 'Fighting over the orchard lets ten years of resentment surface indirectly without lecturing the reader.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'When is "as you know, Bob" dialogue a craft flaw?',
                        'prompt' => 'Choose the clearest diagnosis:',
                        'options' => [
                            'When two characters explain shared history solely to inform the reader.',
                            'Whenever a character uses another character’s first name.',
                            'Whenever dialogue lasts longer than two lines.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Exposition feels natural when one character genuinely needs the information or challenges a rival’s version of events.',
                    ],
                ],
            ],
            [
                'slug' => 'dial_beats_1',
                'family' => 'lds_dialogue',
                'version' => 1,
                'title' => 'Action Beats vs. Dialogue Tags',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => '"I didn’t touch the safe," he smiled.',
                        'prompt' => 'Why does "he smiled" fail as a dialogue tag here?',
                        'options' => [
                            'Smiling is a facial action, not a verb of speech; punctuate it as its own sentence.',
                            'Characters should never smile when lying.',
                            'Safe-cracking scenes require shouted dialogue.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Use a period: `"I didn’t touch the safe." He smiled.` — turning it into a clean action beat.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Which tag choice stays invisible while keeping speaker clarity?',
                        'prompt' => 'Select the cleanest line:',
                        'options' => [
                            '"Check the manifest," Clara pontificated.',
                            '"Check the manifest," Clara said, tapping the ledger.',
                            '"Check the manifest," Clara articulated crisply.',
                        ],
                        'correct' => 1,
                        'explanation' => '"Said" disappears cleanly for the reader while the concrete action beat adds authority.',
                    ],
                ],
            ],
            [
                'slug' => 'dial_voice_contrast_1',
                'family' => 'lds_dialogue',
                'version' => 1,
                'title' => 'Voice Differentiation',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'A hurried dockmaster and a cautious archivist discover a waterlogged crate.',
                        'prompt' => 'Which pair of lines differentiates their voices without relying on phonetic accents?',
                        'options' => [
                            '"That crate is wet." "Yes, it is very wet indeed."',
                            '"Pry it open—tide’s in ten." "Wait; if it’s vellum, air will curl the edges."',
                            '"Look at the water on this crate!" "I see the water on this crate!"',
                        ],
                        'correct' => 1,
                        'explanation' => 'Syntax length, priorities (tide vs. vellum), and vocabulary distinguish characters organically.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'What is the fastest way to test if your dialogue voices have merged?',
                        'prompt' => 'Choose the most reliable craft test:',
                        'options' => [
                            'Cover the speaker tags in a 10-line exchange and check if you can still tell who is speaking.',
                            'Give every character a catchphrase.',
                            'Make every character speak in fragments.',
                        ],
                        'correct' => 0,
                        'explanation' => 'The tag-cover test immediately reveals whether rhythm and worldview are distinct.',
                    ],
                ],
            ],

            // ── 5. Meter & Form (lds_form — Meter & Form) ───────────────────
            [
                'slug' => 'form_cadence_1',
                'family' => 'lds_form',
                'version' => 1,
                'title' => 'Sentence Cadence & Pacing',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'A character is sprinting through a collapsing market alley.',
                        'prompt' => 'Which sentence rhythm matches high-urgency action?',
                        'options' => [
                            'Canvas tore overhead. Beams cracked. She ducked under a falling cart and kept running.',
                            'As the canvas above her head began to tear and the wooden beams cracked loudly, she carefully ducked beneath a falling cart while continuing her run.',
                            'The market alley was collapsing rapidly around her as she ran.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Short, punchy clauses accelerate reading speed and mirror physical adrenaline.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'How do skilled prose writers keep a long reflective paragraph from feeling monotonous?',
                        'prompt' => 'Choose the core rhythm principle:',
                        'options' => [
                            'Keep every sentence exactly 12 words long.',
                            'Vary sentence length and openings so short landing lines punctuate longer flowing sentences.',
                            'Remove all commas.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Contrast between expansive clauses and crisp short landing sentences creates musical prose.',
                    ],
                ],
            ],
            [
                'slug' => 'form_volta_1',
                'family' => 'lds_form',
                'version' => 1,
                'title' => 'The Volta & Structural Turn',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'In classical sonnet craft (and tight flash fiction), what is the "volta"?',
                        'prompt' => 'Select the accurate craft definition:',
                        'options' => [
                            'The opening title line.',
                            'The structural turn where argument, perspective, or emotional tension pivots.',
                            'A mandatory rhyme on every third word.',
                        ],
                        'correct' => 1,
                        'explanation' => 'The volta creates surprise and resonance by reframing everything that came before the turn.',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Where does the classic Shakespearean sonnet place its sharpest turn?',
                        'prompt' => 'Choose the traditional position:',
                        'options' => [
                            'Line 1.',
                            'At line 9 or the closing couplet (lines 13–14).',
                            'Only in the footnote.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Shakespearean sonnets pivot at the third quatrain (line 9) or snap shut in the final rhyming couplet.',
                    ],
                ],
            ],
            [
                'slug' => 'form_iambic_1',
                'family' => 'lds_form',
                'version' => 1,
                'title' => 'Hearing Meter & Stress',
                'pass_score' => 2,
                'questions' => [
                    [
                        'id' => 'q1',
                        'excerpt' => 'Listen to the stress pattern: "The HEARTH burns LOW be-NEATH the WIN-ter RAIN."',
                        'prompt' => 'What meter does this line follow?',
                        'options' => [
                            'Iambic pentameter (five unstressed-STRESSED pairs).',
                            'Haiku 5-7-5.',
                            'Free verse with zero rhythmic regularity.',
                        ],
                        'correct' => 0,
                        'explanation' => 'Five da-DUM feet = classic iambic pentameter (10 syllables, rising heartbeat cadence).',
                    ],
                    [
                        'id' => 'q2',
                        'excerpt' => 'Why do prose novelists still study poetic stress and meter?',
                        'prompt' => 'Choose the practical payoff for fiction:',
                        'options' => [
                            'So every chapter rhymes.',
                            'Ending a key sentence on a strong stressed syllable gives emotional lines unmistakable weight.',
                            'It increases word count automatically.',
                        ],
                        'correct' => 1,
                        'explanation' => 'Cadence and terminal stress control which lines linger in a reader’s memory.',
                    ],
                ],
            ],
        ];

        $catalog = [];
        foreach ($drills as $d) {
            $catalog[$d['slug']] = $d;
        }
        return $catalog;
    }
}

/* ============================================================
   PURE DETERMINISTIC GRADING KERNEL (UNIT TESTABLE)
============================================================ */

if (!function_exists('hw_lds_grade_study')) {
    /**
     * Deterministically grade a Tier A Craft Study submission.
     *
     * @param string              $slug
     * @param array<string, int>  $answers Map of question_id => chosen option index
     * @return array{ok:bool,passed:bool,score:int,max_score:int,pass_score:int,family:string,version:int,feedback:list<array{id:string,correct:bool,explanation:string}>,error:string}
     */
    function hw_lds_grade_study($slug, array $answers) {
        $slug = sanitize_key((string) $slug);
        $catalog = hw_lds_drill_catalog();
        if (!isset($catalog[$slug])) {
            return [
                'ok' => false,
                'passed' => false,
                'score' => 0,
                'max_score' => 0,
                'pass_score' => 0,
                'family' => '',
                'version' => 0,
                'feedback' => [],
                'error' => 'unknown_study',
            ];
        }

        $study = $catalog[$slug];
        $score = 0;
        $max = count($study['questions']);
        $feedback = [];

        foreach ($study['questions'] as $q) {
            $qid = (string) $q['id'];
            $chosen = isset($answers[$qid]) ? (int) $answers[$qid] : -1;
            $is_correct = ($chosen === (int) $q['correct']);
            if ($is_correct) {
                $score += 1;
            }
            $feedback[] = [
                'id' => $qid,
                'correct' => $is_correct,
                'explanation' => (string) $q['explanation'],
            ];
        }

        $pass_score = max(1, (int) ($study['pass_score'] ?? $max));
        return [
            'ok' => true,
            'passed' => $score >= $pass_score,
            'score' => $score,
            'max_score' => $max,
            'pass_score' => $pass_score,
            'family' => (string) $study['family'],
            'version' => (int) $study['version'],
            'feedback' => $feedback,
            'error' => '',
        ];
    }
}

/* ============================================================
   SUBMIT ATTEMPT, EVIDENCE PORTFOLIO & BADGE EVALUATION
============================================================ */

if (!function_exists('hw_lds_user_evidence_counts')) {
    /**
     * Read-only count of verified evidence per LDS family for $user_id.
     *
     * @return array<string, int>
     * @param mixed $user_id
     */
    function hw_lds_user_evidence_counts($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        global $wpdb;
        $tbl = hw_lds_evidence_table();
        if (!isset($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT family, COUNT(*) AS cnt FROM %i
             WHERE user_id=%d AND verification_mode IN ('automated_drill','manuscript_proof','peer_curated')
             GROUP BY family",
            $tbl,
            $user_id
        ), ARRAY_A);
        $out = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $out[(string) $r['family']] = (int) $r['cnt'];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_lds_evaluate_badges')) {
    /**
     * Award Hexagon Craft Proof badge tiers from verified hw_lds_evidence counts.
     *
     * @return list<array{family:string,tier:int}>
     * @param mixed $user_id
     */
    function hw_lds_evaluate_badges($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_progression_badge_catalog') || !function_exists('hw_progression_award_badge')) {
            return [];
        }
        $counts = hw_lds_user_evidence_counts($user_id);
        $catalog = hw_progression_badge_catalog();
        $newly = [];
        foreach ($catalog as $family => $def) {
            if (($def['badge_class'] ?? '') !== 'proof') {
                continue;
            }
            $val = (int) ($counts[$family] ?? 0);
            foreach ((array) ($def['tiers'] ?? []) as $t) {
                $tier = (int) ($t['tier'] ?? 0);
                $thresh = (int) ($t['threshold'] ?? 0);
                if ($tier > 0 && $val >= $thresh) {
                    if (hw_progression_award_badge($user_id, $family, $tier)) {
                        $newly[] = ['family' => $family, 'tier' => $tier];
                    }
                }
            }
        }
        return $newly;
    }
}

if (!function_exists('hw_lds_submit_attempt')) {
    /**
     * Grade, persist attempt, record verified evidence on first pass, award +25 lifetime XP,
     * and evaluate LDS Hexagon Craft Proof badges.
     *
     * @param array<string, int> $answers
     * @return array<string, mixed>
     * @param mixed $slug
     * @param mixed $user_id
     */
    function hw_lds_submit_attempt($user_id, $slug, array $answers) {
        $user_id = absint($user_id);
        $slug = sanitize_key((string) $slug);
        if ($user_id <= 0) {
            return ['ok' => false, 'error' => 'sign_in_required'];
        }

        $grade = hw_lds_grade_study($slug, $answers);
        if (empty($grade['ok'])) {
            return $grade;
        }

        global $wpdb;
        $att_tbl = hw_lds_attempts_table();
        $ev_tbl = hw_lds_evidence_table();
        $now = current_time('mysql');

        $wpdb->insert(
            $att_tbl,
            [
                'user_id' => $user_id,
                'study_slug' => $slug,
                'study_version' => (int) $grade['version'],
                'passed' => $grade['passed'] ? 1 : 0,
                'score' => (int) $grade['score'],
                'max_score' => (int) $grade['max_score'],
                'answers_json' => wp_json_encode($answers),
                'created_at' => $now,
            ],
            ['%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s']
        );

        $first_pass = false;
        $xp_granted = 0;
        $newly_awarded = [];

        if (!empty($grade['passed'])) {
            $source_ref = $slug . '_v' . (int) $grade['version'];
            $already = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE user_id=%d AND source_type='drill' AND source_ref=%s LIMIT 1",
                $ev_tbl,
                $user_id,
                $source_ref
            ));

            if ($already <= 0) {
                $ins = $wpdb->insert(
                    $ev_tbl,
                    [
                        'user_id' => $user_id,
                        'family' => (string) $grade['family'],
                        'source_type' => 'drill',
                        'source_ref' => $source_ref,
                        'study_version' => (int) $grade['version'],
                        'verification_mode' => 'automated_drill',
                        'is_public' => 0,
                        'created_at' => $now,
                    ],
                    ['%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s']
                );
                if ($ins !== false) {
                    $first_pass = true;
                    if (function_exists('hw_gam_award')) {
                        $aw = hw_gam_award($user_id, 'author', 'craft_study_pass', 'lds_' . $source_ref);
                        $xp_granted = (int) ($aw['granted'] ?? 0);
                    }
                    $newly_awarded = hw_lds_evaluate_badges($user_id);
                }
            }
        }

        $grade['first_pass'] = $first_pass;
        $grade['xp_granted'] = $xp_granted;
        $grade['newly_awarded'] = $newly_awarded;
        return $grade;
    }
}

/* ============================================================
   TIER B — AUTOMATED STORY MANAGER MANUSCRIPT PROOFS
============================================================ */

if (!function_exists('hw_lds_verify_manuscript_proofs')) {
    /**
     * Server-side verification of real author manuscript discipline (never raw word spam):
     * - Structural Arc Completion (lds_structure): >= 5 published chapters >= 500 words in one story.
     * - Completed Work (laurel_finished_work): published story >= 8 chapters & >= 15,000 words.
     *
     * @return array{ok:bool,new_proofs:list<string>,badges:list<array{family:string,tier:int}>}
     * @param mixed $user_id
     */
    function hw_lds_verify_manuscript_proofs($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'new_proofs' => [], 'badges' => []];
        }
        global $wpdb;
        $ev_tbl = hw_lds_evidence_table();
        $now = current_time('mysql');
        $new_proofs = [];

        $stories = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $user_id,
            'posts_per_page' => 50,
            'fields' => 'ids',
        ]);

        foreach ($stories as $story_id) {
            $story_id = (int) $story_id;
            $chapters = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'author' => $user_id,
                'posts_per_page' => 200,
                'meta_key' => 'story',
                'meta_value' => (string) $story_id,
            ]);
            $qualified_chapters = 0;
            $total_words = 0;
            foreach ($chapters as $ch) {
                $wc = str_word_count(wp_strip_all_tags((string) $ch->post_content));
                if ($wc >= 500) {
                    $qualified_chapters += 1;
                    $total_words += $wc;
                }
            }

            if ($qualified_chapters >= 5) {
                $ref = 'arc_story_' . $story_id;
                $exists = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM %i WHERE user_id=%d AND source_type='manuscript' AND source_ref=%s LIMIT 1",
                    $ev_tbl,
                    $user_id,
                    $ref
                ));
                if ($exists <= 0) {
                    $wpdb->insert(
                        $ev_tbl,
                        [
                            'user_id' => $user_id,
                            'family' => 'lds_revision',
                            'source_type' => 'manuscript',
                            'source_ref' => $ref,
                            'study_version' => 1,
                            'verification_mode' => 'manuscript_proof',
                            'is_public' => 0,
                            'created_at' => $now,
                        ],
                        ['%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s']
                    );
                    $new_proofs[] = $ref;
                }
            }

            if ($qualified_chapters >= 8 && $total_words >= 15000) {
                $ref = 'completed_story_' . $story_id;
                $exists = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM %i WHERE user_id=%d AND source_type='manuscript' AND source_ref=%s LIMIT 1",
                    $ev_tbl,
                    $user_id,
                    $ref
                ));
                if ($exists <= 0) {
                    $wpdb->insert(
                        $ev_tbl,
                        [
                            'user_id' => $user_id,
                            'family' => 'lds_form',
                            'source_type' => 'manuscript',
                            'source_ref' => $ref,
                            'study_version' => 1,
                            'verification_mode' => 'manuscript_proof',
                            'is_public' => 0,
                            'created_at' => $now,
                        ],
                        ['%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s']
                    );
                    $new_proofs[] = $ref;
                }
            }
        }

        $badges = hw_lds_evaluate_badges($user_id);
        return ['ok' => true, 'new_proofs' => $new_proofs, 'badges' => $badges];
    }
}

/* ============================================================
   AJAX HANDLERS & [hw_craft_studies] SHORTCODE
============================================================ */

add_action('wp_ajax_hw_lds_submit_attempt', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $slug = isset($_POST['study_slug']) ? sanitize_key(wp_unslash($_POST['study_slug'])) : '';
    // JSON (or array) body: decoded and shape-checked below, stored via wp_json_encode().
    $raw_answers = isset($_POST['answers'])
        ? filter_var(wp_unslash($_POST['answers']), FILTER_UNSAFE_RAW, is_array($_POST['answers']) ? FILTER_REQUIRE_ARRAY : 0)
        : '';
    $answers = is_string($raw_answers) ? json_decode($raw_answers, true) : (is_array($raw_answers) ? $raw_answers : []);
    if (!is_array($answers)) {
        $answers = [];
    }
    $res = hw_lds_submit_attempt(get_current_user_id(), $slug, $answers);
    if (empty($res['ok'])) {
        wp_send_json_error($res, 400);
    }
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_lds_sync_manuscript_proofs', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $res = hw_lds_verify_manuscript_proofs(get_current_user_id());
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_lds_toggle_evidence_public', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $ev_id = isset($_POST['evidence_id']) ? absint($_POST['evidence_id']) : 0;
    $is_public = !empty($_POST['is_public']) ? 1 : 0;
    if ($ev_id <= 0) {
        wp_send_json_error(['message' => __('Invalid evidence ID.', 'default')], 400);
    }
    global $wpdb;
    $wpdb->update(
        hw_lds_evidence_table(),
        ['is_public' => $is_public],
        ['id' => $ev_id, 'user_id' => get_current_user_id()],
        ['%d'],
        ['%d', '%d']
    );
    wp_send_json_success(['evidence_id' => $ev_id, 'is_public' => (bool) $is_public]);
});

if (!function_exists('hw_lds_user_stats')) {
    /**
     * Read-only Craft Studies personal stats (All-Time & Averages) for Stats & Leaderboard.
     *
     * @param int $user_id
     * @return array<string, mixed>
     */
    function hw_lds_user_stats($user_id) {
        $user_id = absint($user_id);
        $counts = hw_lds_user_evidence_counts($user_id);
        $verified_total = 0;
        $active_seals = 0;
        foreach (['lds_pov', 'lds_continuity', 'lds_revision', 'lds_dialogue', 'lds_form'] as $fam) {
            $c = (int) ($counts[$fam] ?? 0);
            $verified_total += min(4, $c);
            if ($c > 0) {
                $active_seals += 1;
            }
        }

        $total_attempts = 0;
        $total_correct = 0;
        $total_max = 0;
        $passed_attempts = 0;
        $best_streak = 0;
        $cur_streak = 0;

        if ($user_id > 0) {
            global $wpdb;
            $att_tbl = hw_lds_attempts_table();
            if (isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $att_tbl)) === $att_tbl) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT score, max_score, passed FROM %i WHERE user_id=%d ORDER BY id ASC LIMIT 500',
                    $att_tbl,
                    $user_id
                ), ARRAY_A);
                if (is_array($rows)) {
                    foreach ($rows as $r) {
                        $total_attempts += 1;
                        $sc = (int) ($r['score'] ?? 0);
                        $mx = (int) ($r['max_score'] ?? 0);
                        $total_correct += $sc;
                        $total_max += $mx;
                        if (!empty($r['passed'])) {
                            $passed_attempts += 1;
                            $cur_streak += max(1, $sc);
                            if ($cur_streak > $best_streak) {
                                $best_streak = $cur_streak;
                            }
                        } else {
                            $cur_streak = 0;
                        }
                    }
                }
            }
        }

        $accuracy = $total_max > 0 ? (int) round(($total_correct / $total_max) * 100) : 0;
        $pass_rate = $total_attempts > 0 ? (int) round(($passed_attempts / $total_attempts) * 100) : 0;
        $avg_score = $total_attempts > 0 ? round($total_correct / $total_attempts, 1) : 0;

        return [
            'allTime' => [
                'accuracy' => $accuracy,
                'bestStreak' => $best_streak,
                'passedStudies' => $passed_attempts,
                'verifiedTotal' => $verified_total,
                'verifiedMax' => 20,
                'activeSeals' => $active_seals,
            ],
            'averages' => [
                'accuracy' => $accuracy,
                'passRate' => $pass_rate,
                'avgScore' => $avg_score,
                'totalAttempts' => $total_attempts,
            ],
        ];
    }
}

if (!function_exists('hw_lds_leaderboard')) {
    /**
     * Read-only All-Time Craft Studies leaderboard (by Verified Proofs).
     *
     * @param int $current_user_id
     * @param int $limit
     * @return array{rows:list<array<string,mixed>>,me:array<string,mixed>|null}
     */
    function hw_lds_leaderboard($current_user_id, $limit = 6) {
        $current_user_id = absint($current_user_id);
        $limit = max(1, min(20, absint($limit)));
        global $wpdb;
        $ev_tbl = hw_lds_evidence_table();
        if (!isset($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ev_tbl)) !== $ev_tbl) {
            return ['rows' => [], 'me' => null];
        }

        $all = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, COUNT(*) AS proofs
             FROM %i
             WHERE verification_mode IN ('automated_drill','manuscript_proof','peer_curated')
             GROUP BY user_id
             ORDER BY proofs DESC, MIN(id) ASC
             LIMIT 100",
            $ev_tbl
        ), ARRAY_A);

        $rows = [];
        $me = null;
        if (is_array($all)) {
            $rank = 0;
            foreach ($all as $r) {
                $rank += 1;
                $uid = (int) ($r['user_id'] ?? 0);
                $proofs = min(20, (int) ($r['proofs'] ?? 0));
                $u = get_userdata($uid);
                $name = ($u && !empty($u->display_name)) ? (string) $u->display_name : ('Writer #' . $uid);
                $tier = $proofs >= 12 ? 4 : ($proofs >= 6 ? 3 : ($proofs >= 3 ? 2 : 1));
                $entry = [
                    'rank' => $rank,
                    'userId' => $uid,
                    'name' => $uid === $current_user_id ? __('You', 'default') : $name,
                    'sub' => sprintf(__('%d / 20 Proofs', 'default'), $proofs),
                    'score' => sprintf(__('%d Proofs', 'default'), $proofs),
                    'sealSymbol' => 'lds_revision',
                    'sealTier' => $tier,
                    'isMe' => ($uid === $current_user_id),
                ];
                if ($rank <= $limit) {
                    $rows[] = $entry;
                }
                if ($uid === $current_user_id) {
                    $me = $entry;
                }
            }
        }
        return ['rows' => $rows, 'me' => $me];
    }
}

if (!function_exists('hw_lds_build_bootstrap')) {
    /**
     * Build the Craft Studies bootstrap payload for a logged-in user.
     *
     * @param int $uid
     * @return array<string, mixed>
     */
    function hw_lds_build_bootstrap($uid) {
        $uid = absint($uid);
        $drills = hw_lds_drill_catalog();
        $counts = hw_lds_user_evidence_counts($uid);
        $nonce = wp_create_nonce('hw_lds_nonce');
        $family_labels = [
            'lds_pov' => __('Point of View', 'default'),
            'lds_continuity' => __('Plot Continuity', 'default'),
            'lds_revision' => __('Sharp Editing', 'default'),
            'lds_dialogue' => __('Natural Dialogue', 'default'),
            'lds_form' => __('Rhythm & Flow', 'default'),
        ];
        $tier_names = [1 => 'Bronze', 2 => 'Silver', 3 => 'Gold', 4 => 'Ember'];

        $families_payload = [];
        $verified_total = 0;
        foreach ($family_labels as $fam => $label) {
            $cnt = (int) ($counts[$fam] ?? 0);
            $verified_total += min(4, $cnt);
            $tier = max(1, min(4, $cnt > 0 ? $cnt : 1));
            $families_payload[] = [
                'slug' => $fam,
                'label' => $label,
                'count' => $cnt,
                'totalDrills' => 4,
                'tier' => $tier,
                'tierName' => $cnt > 0 ? ($tier_names[$tier] ?? 'Bronze') : 'Unranked',
                'locked' => $cnt <= 0,
            ];
        }

        $questions_payload = [];
        foreach ($drills as $d) {
            foreach ((array) ($d['questions'] ?? []) as $q) {
                $questions_payload[] = [
                    'studySlug' => (string) ($d['slug'] ?? ''),
                    'studyTitle' => (string) ($d['title'] ?? ''),
                    'family' => (string) ($d['family'] ?? ''),
                    'qid' => (string) ($q['id'] ?? ''),
                    'excerpt' => (string) ($q['excerpt'] ?? ''),
                    'prompt' => (string) ($q['prompt'] ?? ''),
                    'options' => array_values((array) ($q['options'] ?? [])),
                    'correct' => (int) ($q['correct'] ?? 0),
                    'explanation' => (string) ($q['explanation'] ?? ''),
                ];
            }
        }

        return [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => $nonce,
            'verifiedTotal' => $verified_total,
            'verifiedMax' => 20,
            'families' => $families_payload,
            'questions' => $questions_payload,
            'stats' => hw_lds_user_stats($uid),
            'leaderboard' => hw_lds_leaderboard($uid),
        ];
    }
}

if (function_exists('add_shortcode')) {
add_shortcode('hw_craft_studies', static function () {
    if (!is_user_logged_in()) {
        return '<div class="hw-lds-desk"><p>' . esc_html__('Sign in to practice Craft Studies.', 'default') . '</p></div>';
    }
    if (function_exists('hw_frontend_enqueue_island')) {
        hw_frontend_enqueue_island('craft-studies');
    }
    $uid = get_current_user_id();
    $boot = hw_lds_build_bootstrap($uid);
    $boot['initialTab'] = 'craft';
    if (function_exists('hw_studio_build_bootstrap')) {
        $boot['soloStudio'] = hw_studio_build_bootstrap($uid);
    }

    return '<div id="hw-craft-studies-root" data-hw-island="craft-studies"></div>'
        . '<script>window.__HW_CRAFT_STUDIES__=' . wp_json_encode($boot) . ';</script>';
});
}
