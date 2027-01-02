import type { WorldSetting } from "./mapModel";
import type { SculptBrush } from "./worldSculpt";
import { GROUND_DECAL_VARIANTS_BY_GENRE, getDecalVariantsForSetting, DOCK_BY_SETTING, HOUSE_BY_SETTING, KEEP_BY_SETTING, MANOR_BY_SETTING, TREE_VARIANTS, type Tier3VariantOption } from "./tier3BrushMapData";

export function getTier3VariantsForBrushExtra(brush: SculptBrush, setting: WorldSetting): readonly Tier3VariantOption[] {
  void getDecalVariantsForSetting; void DOCK_BY_SETTING; void HOUSE_BY_SETTING; void KEEP_BY_SETTING; void MANOR_BY_SETTING; void TREE_VARIANTS;
  switch (brush) {
    case "fp_hearth":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i64-warp-core-int", label: "Warp Core" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i69-lab-specimen", label: "Lab Vat" },
            { id: "px:interiors:i118-quantum-server-core", label: "Quantum Server Core" },
            { id: "px:interiors:i121-airlock-bulkhead-door", label: "Airlock Bulkhead Door" },
            { id: "px:interiors:i122-droid-charging-dock", label: "Droid Charging Dock" },
            { id: "px:interiors:i125-fusion-power-conduit", label: "Fusion Power Conduit" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i114-modern-fireplace-tv", label: "Modern Fireplace TV" },
              { id: "px:interiors:i106-modern-refrigerator", label: "Modern Refrigerator" },
              { id: "px:interiors:i108-washer-dryer-unit", label: "Washer-Dryer Unit" },
              { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
            ]
          : setting === "historical"
            ? [
                { id: "int_hearth_fire", label: "Stone Hearth" },
                { id: "px:interiors:i99-cast-iron-radiator", label: "Cast-Iron Radiator" },
                { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
                { id: "px:interiors:i50-chandelier-floor", label: "Chandelier" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i129-oil-drum-stove", label: "Oil Drum Stove" },
                  { id: "px:interiors:i132-water-purifier-rig", label: "Water Purifier Rig" },
                  { id: "px:interiors:i135-diesel-generator-int", label: "Diesel Generator" },
                  { id: "int_hearth_fire", label: "Stone Hearth" },
                ]
              : [
                  { id: "int_hearth_fire", label: "Stone Hearth" },
                  { id: "px:interiors:i83-hearth-cauldron-rack", label: "Hearth Cauldron Rack" },
                  { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
                  { id: "px:interiors:i50-chandelier-floor", label: "Chandelier" },
                  { id: "px:dungeon:d34-brazier-lit", label: "Lit Brazier" },
                ];
    case "fp_rug":
      return [
        { id: "px:interiors:i36-rug-ornate", label: "Ornate Rug" },
        { id: "int_woven_rug", label: "Woven Rug" },
        { id: "px:interiors:i41-royal-throne", label: "Royal Throne" },
        { id: "px:dungeon:d45-boss-altar-arcane", label: "Arcane Altar" },
        { id: "px:interiors:i42-grand-piano", label: "Grand Piano" },
        { id: "px:fantasy:f22-fountain", label: "Fountain" },
        ...GROUND_DECAL_VARIANTS_BY_GENRE.interiors,
      ];
    case "fp_chest":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i66-armory-locker", label: "Armory Locker" },
            { id: "px:interiors:i67-cargo-bay-stack", label: "Cargo Stack" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i119-hydroponic-grow-bay", label: "Hydroponic Grow Bay" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i109-home-gym-rack", label: "Home Gym Rack" },
              { id: "px:interiors:i106-modern-refrigerator", label: "Refrigerator" },
              { id: "px:interiors:i108-washer-dryer-unit", label: "Washer-Dryer" },
              { id: "int_bookshelf", label: "Bookshelf" },
            ]
          : setting === "historical"
            ? [
                { id: "px:interiors:i102-bank-safe-vault", label: "Bank Safe Vault" },
                { id: "px:interiors:i101-tailor-mannequin", label: "Tailor Mannequin" },
                { id: "px:interiors:i46-wardrobe", label: "Wardrobe" },
                { id: "px:interiors:i49-grandfather-clock", label: "Grandfather Clock" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i133-gun-locker-cage", label: "Gun Locker Cage" },
                  { id: "px:interiors:i134-barricade-shelf", label: "Barricade Shelf" },
                  { id: "px:interiors:i139-ration-supply-pallet", label: "Ration Supply Pallet" },
                  { id: "px:interiors:19-treasure-chest", label: "Supply Chest" },
                ]
              : [
                  { id: "px:interiors:19-treasure-chest", label: "Treasure Chest" },
                  { id: "px:interiors:i84-guild-trophy-rack", label: "Guild Trophy Rack" },
                  { id: "px:interiors:i87-potion-apothecary-cabinet", label: "Apothecary Cabinet" },
                  { id: "px:interiors:i88-mead-keg-stand", label: "Mead Keg Stand" },
                  { id: "px:interiors:i91-wizard-book-pile", label: "Wizard Book Pile" },
                  { id: "px:interiors:i46-wardrobe", label: "Wardrobe" },
                  { id: "px:interiors:i44-wine-rack", label: "Wine Rack" },
                  { id: "px:interiors:i49-grandfather-clock", label: "Grandfather Clock" },
                  { id: "px:interiors:i48-armor-stand", label: "Armor Stand" },
                  { id: "int_bookshelf", label: "Bookshelf" },
                ];
    case "fp_pillar":
      return [
        { id: "nat_ruin_pillars", label: "Stone Pillar" },
        { id: "px:dungeon:d34-brazier-lit", label: "Brazier" },
        { id: "px:fantasy:f22-fountain", label: "Basin" },
      ];
    case "fp_spiral":
      return [{ id: "int_spiral_stair", label: "Spiral Stair" }];
    case "fp_throne":
      return [
        { id: "int_throne_dais", label: "Throne Dais" },
        { id: "int_war_table", label: "War Table" },
        { id: "int_altar_shrine", label: "Altar Shrine" },
        { id: "px:dungeon:d61-bone-throne", label: "Bone Throne" },
        { id: "px:dungeon:d99-ritual-pentagram-dais", label: "Ritual Pentagram Dais" },
        { id: "px:dungeon:d124-boss-portal-altar", label: "Boss Portal Altar" },
      ];
    case "fp_alchemy":
      return [
        { id: "int_alchemy_bench", label: "Alchemy Bench" },
        { id: "int_scribing_desk", label: "Cartographer Desk" },
        { id: "int_writing_desk", label: "Writing Desk" },
        { id: "int_lab_counter", label: "Lab Counter" },
        { id: "px:interiors:i80-enchanting-table", label: "Enchanting Table" },
        { id: "px:interiors:i81-scrying-orb-pedestal", label: "Scrying Orb Pedestal" },
        { id: "px:interiors:i85-wizard-orrery", label: "Wizard Orrery" },
        { id: "px:interiors:i90-tapestry-loom", label: "Tapestry Loom" },
        { id: "px:interiors:i95-printing-press", label: "Printing Press" },
        { id: "px:interiors:i103-drafting-table", label: "Drafting Table" },
        { id: "px:interiors:i120-fabricator-replicator", label: "Fabricator Replicator" },
        { id: "px:interiors:i126-weapon-mod-bench", label: "Weapon Mod Bench" },
        { id: "px:interiors:i128-scrap-workbench", label: "Scrap Workbench" },
        { id: "px:interiors:i137-chem-distillery-int", label: "Chem Distillery" },
      ];
    case "fp_bookshelf":
      return setting === "scifi"
        ? [{ id: "int_server_rack", label: "Server Rack" }, { id: "int_bookshelf", label: "Archive Shelf" }]
        : [{ id: "int_bookshelf", label: "Bookshelf" }, { id: "int_weapon_rack", label: "Weapon Rack" }, { id: "px:dungeon:d116-scroll-archive-rack", label: "Scroll Archive Rack" }];
    case "fp_weapons":
      return [
        { id: "int_weapon_rack", label: "Weapon Rack" },
        { id: "int_sandbag_cover", label: "Sandbag Cover" },
        { id: "px:dungeon:d42-sarcophagus-closed", label: "Sarcophagus" },
        { id: "px:dungeon:d84-war-banner-crimson", label: "Crimson War Banner" },
        { id: "px:dungeon:d85-war-banner-violet", label: "Violet War Banner" },
        { id: "px:dungeon:d86-weapon-rack-polearms", label: "Polearm Rack" },
        { id: "px:dungeon:d87-shield-rack", label: "Shield Rack" },
        { id: "px:dungeon:d88-crossbow-turret", label: "Crossbow Turret" },
      ];
    case "fp_harp":
      return [
        { id: "int_grand_harp", label: "Concert Harp" },
        { id: "px:interiors:i89-bard-harp-stool", label: "Bard Harp & Stool" },
        { id: "px:interiors:i94-gramophone-stand", label: "Gramophone Stand" },
        { id: "px:interiors:i98-brass-globe-stand", label: "Brass Globe Stand" },
        { id: "int_lounge_sofa", label: "Lounge Sofa" },
        { id: "int_hearth_rug", label: "Tapestry Rug" },
        { id: "px:fantasy:f22-fountain", label: "Fountain Basin" },
      ];
    // Environment / Dungeon / Cavern / Wilds (Full Dungeon & Cavern v4.5 Atlases)
    case "cave_crystal":
      return [
        { id: "px:cavern:c37-crystal-cyan", label: "Cyan Crystal" },
        { id: "px:cavern:c37b-crystal-amethyst", label: "Amethyst Crystal" },
        { id: "px:cavern:c37c-crystal-amber", label: "Amber Crystal" },
        { id: "px:cavern:c37d-crystal-ruby", label: "Ruby Crystal" },
        { id: "px:cavern:c55-giant-crystal-spire-cyan", label: "Giant Cyan Spire" },
        { id: "px:cavern:c56-giant-crystal-spire-amethyst", label: "Giant Amethyst Spire" },
        { id: "px:cavern:c57-giant-crystal-spire-amber", label: "Giant Amber Spire" },
        { id: "px:cavern:c58-crystal-arch", label: "Crystal Arch" },
        { id: "px:cavern:c60-geode-cluster", label: "Geode Cluster" },
        { id: "px:cavern:c68-obsidian-spire", label: "Obsidian Spire" },
        { id: "px:cavern:c69-basalt-pillar-hex", label: "Hex Basalt Pillar" },
        { id: "px:cavern:c70-flowstone-cascade", label: "Flowstone Cascade" },
        { id: "px:cavern:c38-ore-gold", label: "Gold Ore" },
        { id: "px:cavern:c38b-ore-iron", label: "Iron Ore" },
        { id: "px:cavern:c38c-ore-mithril", label: "Mithril Ore" },
        { id: "px:cavern:c91-ore-vein-gold", label: "Gold Ore Vein" },
        { id: "px:cavern:c92-ore-vein-mithril", label: "Mithril Ore Vein" },
        { id: "px:cavern:c93-ore-vein-ruby", label: "Ruby Ore Vein" },
        { id: "px:cavern:c94-ice-stalagmite", label: "Ice Stalagmite" },
        { id: "px:cavern:c108-stalagmite-arch-natural", label: "Natural Stalagmite Arch" },
        { id: "px:cavern:c111-ice-crystal-arch", label: "Ice Crystal Arch" },
        { id: "px:cavern:c39-stalagmite-lg", label: "Stalagmite" },
        { id: "px:cavern:c42-cave-boulder", label: "Cave Boulder" },
      ];
    case "cave_pillar":
      return [
        { id: "px:dungeon:d31-pillar-intact", label: "Stone Pillar" },
        { id: "px:dungeon:d31b-pillar-mossy", label: "Mossy Pillar" },
        { id: "px:dungeon:d31c-pillar-obsidian", label: "Obsidian Pillar" },
        { id: "px:dungeon:d32-pillar-broken", label: "Broken Pillar" },
        { id: "px:dungeon:d33-pillar-chained", label: "Chained Pillar" },
        { id: "px:dungeon:d100-obsidian-pillar-runed", label: "Runed Obsidian Pillar" },
        { id: "px:cavern:c40-cave-column", label: "Cave Column" },
        { id: "px:dungeon:d59-statue-gargoyle", label: "Gargoyle Statue" },
        { id: "px:dungeon:d59c-statue-gold", label: "Gold Statue" },
        { id: "px:dungeon:d64-demon-statue", label: "Demon Statue" },
        { id: "px:dungeon:d65-knight-statue", label: "Knight Statue" },
        { id: "px:dungeon:d66-gargoyle-perch", label: "Gargoyle Perch" },
        { id: "px:dungeon:d101-stone-golem-dormant", label: "Dormant Stone Golem" },
        { id: "px:dungeon:d70-runic-obelisk", label: "Runic Obelisk" },
        { id: "px:dungeon:d71-teleport-archway", label: "Teleport Archway" },
        { id: "px:dungeon:d72-vault-door", label: "Vault Door" },
        { id: "px:dungeon:d79-ossuary-wall", label: "Ossuary Wall" },
        { id: "px:dungeon:d105-sewer-sluice-arch", label: "Sewer Sluice Arch" },
        { id: "px:dungeon:d115-collapsed-arch-rubble", label: "Collapsed Arch Rubble" },
        { id: "px:dungeon:d119-dwarf-runestone-gate", label: "Dwarf Runestone Gate" },
        { id: "px:dungeon:d122-arrow-slit-bunker", label: "Arrow Slit Bunker" },
      ];
    case "cave_torch":
      return [
        { id: "px:dungeon:d34-brazier-lit", label: "Fire Brazier" },
        { id: "px:dungeon:d34b-brazier-soulfire", label: "Soulfire Brazier" },
        { id: "px:dungeon:d34c-brazier-fel", label: "Fel Brazier" },
        { id: "px:dungeon:d63-summoning-brazier", label: "Summoning Brazier" },
        { id: "px:dungeon:d73-lava-forge", label: "Lava Forge" },
        { id: "px:dungeon:d74-acid-vat", label: "Acid Vat" },
        { id: "px:dungeon:d75-dwarven-anvil", label: "Dwarven Anvil" },
        { id: "px:dungeon:d89-iron-candelabra", label: "Iron Candelabra" },
        { id: "px:dungeon:d104-bellows-quench-station", label: "Bellows Quench Station" },
        { id: "px:dungeon:d107-iron-chandelier-fallen", label: "Fallen Chandelier" },
        { id: "px:dungeon:d110-arcane-crystal-pylon", label: "Arcane Crystal Pylon" },
        { id: "px:dungeon:d111-plague-cauldron", label: "Plague Cauldron" },
        { id: "px:dungeon:d117-iron-brazier-bowl", label: "Iron Brazier Bowl" },
        { id: "px:dungeon:d118-soul-lantern-post", label: "Soul Lantern Post" },
        { id: "px:cavern:c46-campfire-lit", label: "Cave Campfire" },
        { id: "px:cavern:c46b-campfire-soul", label: "Soul Campfire" },
        { id: "px:cavern:c82-cooking-fire", label: "Cooking Fire" },
        { id: "px:cavern:c48-lantern-post", label: "Lantern Post" },
        { id: "px:cavern:c83-lantern-arch", label: "Lantern Arch" },
        { id: "px:cavern:c86-crystal-lantern-post", label: "Crystal Lantern Post" },
        { id: "px:cavern:c112-subterranean-lighthouse", label: "Subterranean Lighthouse" },
        { id: "px:dungeon:d56b-cauldron-arcane", label: "Arcane Cauldron" },
      ];
    case "cave_bridge":
      return [
        { id: "px:cavern:c29-rock-bridge-h", label: "Rock Bridge" },
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:cavern:c59-crystal-bridge", label: "Crystal Bridge" },
        { id: "px:cavern:c98-chasm-bridge-timber", label: "Timber Chasm Bridge" },
        { id: "px:cavern:c102-magma-bridge-basalt", label: "Basalt Magma Bridge" },
        { id: "px:dungeon:d19-bridge-stone-h", label: "Dungeon Bridge" },
        { id: "px:dungeon:d93-bone-bridge", label: "Bone Bridge" },
        { id: "nat_wood_bridge", label: "Timber Bridge" },
      ];
    case "cave_rope_bridge":
      return [
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:cavern:c28-rope-bridge-v", label: "Rope Bridge (V)" },
        { id: "px:cavern:c35-stepping-stones", label: "Stepping Stones" },
        { id: "px:cavern:c98-chasm-bridge-timber", label: "Timber Chasm Bridge" },
      ];
    case "cave_tree":
      return TREE_VARIANTS;
    case "cave_mushroom":
      return [
        { id: "px:dungeon:d37-mushroom-giant-teal", label: "Giant Teal Shroom" },
        { id: "px:dungeon:d37b-mushroom-giant-violet", label: "Giant Violet Shroom" },
        { id: "px:dungeon:d37c-mushroom-giant-amber", label: "Giant Amber Shroom" },
        { id: "px:cavern:c44-mushroom-teal", label: "Cave Shrooms" },
        { id: "px:cavern:c44b-mushroom-violet", label: "Violet Shrooms" },
        { id: "px:cavern:c61-biolum-tree-teal", label: "Biolum Teal Tree" },
        { id: "px:cavern:c62-biolum-tree-violet", label: "Biolum Violet Tree" },
        { id: "px:cavern:c63-giant-spore-cap", label: "Giant Spore Cap" },
        { id: "px:cavern:c64-shelf-fungus-cluster", label: "Shelf Fungus Cluster" },
        { id: "px:cavern:c103-mushroom-ring-fairy", label: "Cave Fairy Ring" },
        { id: "px:cavern:c109-spore-vent-pod", label: "Spore Vent Pod" },
        { id: "px:cavern:c97-spider-cocoon-post", label: "Spider Cocoon Post" },
        { id: "px:cavern:c52-spiderweb", label: "Spiderweb" },
        { id: "px:dungeon:d91-spider-egg-sac", label: "Spider Egg Sac" },
        { id: "px:dungeon:d92-sewer-grate", label: "Sewer Grate" },
        { id: "px:dungeon:d114-rat-nest-debris", label: "Rat Nest Debris" },
        { id: "px:dungeon:d121-dungeon-well-grate", label: "Dungeon Well Grate" },
      ];
    case "cave_waterfall":
      return [
        { id: "px:cavern:c11-cliff-n-waterfall", label: "Cave Waterfall" },
        { id: "px:cavern:c65-waterfall-pool", label: "Underground Waterfall Pool" },
        { id: "px:cavern:c95-frozen-pond", label: "Frozen Pond" },
        { id: "px:cavern:c99-glowing-lily-pool", label: "Glowing Lily Pool" },
        { id: "nat_waterfall_pool", label: "Waterfall Pool" },
        { id: "nat_geyser_vent", label: "Geyser Vent" },
      ];
    case "cave_geyser":
      return [
        { id: "nat_geyser_vent", label: "Geyser Vent" },
        { id: "px:cavern:c66-steam-geyser", label: "Steam Geyser" },
        { id: "px:cavern:c67-magma-vent", label: "Magma Vent" },
        { id: "pa_crater_pond", label: "Crater Pool" },
      ];
    case "cave_camp":
      return [
        { id: "px:cavern:c47-explorer-tent-tan", label: "Explorer Tent" },
        { id: "px:cavern:c47b-explorer-tent-blue", label: "Blue Tent" },
        { id: "px:cavern:c81-miner-camp", label: "Miner Camp" },
        { id: "px:cavern:c49-minecart-ore", label: "Ore Minecart" },
        { id: "px:cavern:c49b-minecart-crystal", label: "Crystal Minecart" },
        { id: "px:cavern:c107-minecart-explosives", label: "Explosives Minecart" },
        { id: "px:cavern:c110-crystal-cart-hauler", label: "Crystal Cart Hauler" },
        { id: "px:cavern:c50-mining-crates", label: "Mining Crates" },
        { id: "px:cavern:c80-dynamite-crate", label: "Dynamite Crate" },
        { id: "px:cavern:c51-cave-rowboat", label: "Cave Rowboat" },
        { id: "px:cavern:c84-wooden-dock", label: "Cave Wooden Dock" },
        { id: "px:cavern:c85-subterranean-skiff", label: "Subterranean Skiff" },
        { id: "px:cavern:c75-mine-headframe", label: "Mine Headframe" },
        { id: "px:cavern:c76-ore-crusher", label: "Ore Crusher" },
        { id: "px:cavern:c77-mine-winch", label: "Mine Winch" },
        { id: "px:cavern:c78-timber-support-arch", label: "Timber Support Arch" },
        { id: "px:cavern:c79-rail-turntable", label: "Rail Turntable" },
        { id: "px:cavern:c87-rope-ladder-cliff", label: "Cliff Rope Ladder" },
        { id: "px:cavern:c88-pulley-lift-cage", label: "Pulley Lift Cage" },
        { id: "px:cavern:c89-sluice-box", label: "Sluice Box" },
        { id: "px:cavern:c90-minecart-dump", label: "Minecart Dump" },
        { id: "px:cavern:c100-collapsed-tunnel", label: "Collapsed Tunnel" },
        { id: "px:cavern:c101-miner-workbench", label: "Miner Workbench" },
        { id: "px:cavern:c105-water-wheel-pump", label: "Water Wheel Pump" },
        { id: "px:cavern:c54-fallen-explorer", label: "Fallen Explorer" },
      ];
    case "cave_cairn":
      return [
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
        { id: "px:cavern:c104-dwarf-forge-shrine", label: "Dwarf Forge Shrine" },
        { id: "px:cavern:c106-cave-altar-crystal", label: "Crystal Cave Altar" },
        { id: "px:cavern:c96-carved-idol", label: "Carved Idol" },
        { id: "px:cavern:c74-sunken-ruin-arch", label: "Sunken Ruin Arch" },
        { id: "px:cavern:c71-fossil-ribcage", label: "Fossil Ribcage" },
        { id: "px:cavern:c72-giant-ammonite", label: "Giant Ammonite" },
        { id: "px:cavern:c73-leviathan-skull", label: "Leviathan Skull" },
        { id: "px:cavern:c34-mine-timber", label: "Mine Timber" },
        { id: "px:cavern:c36-mine-ladder", label: "Mine Ladder" },
        { id: "nat_cairn_marker", label: "Stone Cairn" },
        { id: "nat_standing_stones", label: "Standing Stones" },
        ...GROUND_DECAL_VARIANTS_BY_GENRE.cavern,
      ];
    case "cave_ruins":
      return [
        { id: "px:dungeon:d45-boss-altar-arcane", label: "Arcane Altar" },
        { id: "px:dungeon:d45b-boss-altar-blood", label: "Blood Altar" },
        { id: "px:dungeon:d124-boss-portal-altar", label: "Boss Portal Altar" },
        { id: "px:dungeon:d46-rune-circle-arcane", label: "Rune Circle" },
        { id: "px:dungeon:d99-ritual-pentagram-dais", label: "Ritual Pentagram Dais" },
        { id: "px:dungeon:d97-lich-phylactery-shrine", label: "Lich Phylactery Shrine" },
        { id: "px:dungeon:d123-sunken-sarcophagus-shrine", label: "Sunken Sarcophagus" },
        { id: "px:dungeon:d42-sarcophagus-closed", label: "Sarcophagus" },
        { id: "px:dungeon:d42b-sarcophagus-royal", label: "Royal Tomb" },
        { id: "px:dungeon:d77-oak-coffin-closed", label: "Oak Coffin (Closed)" },
        { id: "px:dungeon:d78-oak-coffin-open", label: "Oak Coffin (Open)" },
        { id: "px:dungeon:d106-catacomb-urn-shelf", label: "Catacomb Urn Shelf" },
        { id: "px:dungeon:d49-treasure-hoard", label: "Treasure Hoard" },
        { id: "px:dungeon:d102-treasure-vault-pile", label: "Treasure Vault Pile" },
        { id: "px:dungeon:d50-chest-closed", label: "Dungeon Chest" },
        { id: "px:dungeon:d83-mimic-chest", label: "Mimic Chest" },
        { id: "px:dungeon:d47-spike-trap-armed", label: "Spike Trap" },
        { id: "px:dungeon:d80-poison-dart-trap", label: "Poison Dart Trap" },
        { id: "px:dungeon:d81-flame-jet-trap", label: "Flame Jet Trap" },
        { id: "px:dungeon:d82-blade-pendulum-trap", label: "Blade Pendulum Trap" },
        { id: "px:dungeon:d108-lever-mechanism", label: "Lever Mechanism" },
        { id: "px:dungeon:d109-pressure-plate-runed", label: "Runed Pressure Plate" },
        { id: "px:dungeon:d60-iron-maiden", label: "Iron Maiden" },
        { id: "px:dungeon:d61-bone-throne", label: "Bone Throne" },
        { id: "px:dungeon:d62-dragon-skull-trophy", label: "Dragon Skull Trophy" },
        { id: "px:dungeon:d67-alchemical-still", label: "Alchemical Still" },
        { id: "px:dungeon:d68-necromancer-desk", label: "Necromancer Desk" },
        { id: "px:dungeon:d69-grimoire-lectern", label: "Grimoire Lectern" },
        { id: "px:dungeon:d76-hanging-prison-cage", label: "Hanging Prison Cage" },
        { id: "px:dungeon:d84-war-banner-crimson", label: "Crimson War Banner" },
        { id: "px:dungeon:d85-war-banner-violet", label: "Violet War Banner" },
        { id: "px:dungeon:d86-weapon-rack-polearms", label: "Polearm Rack" },
        { id: "px:dungeon:d87-shield-rack", label: "Shield Rack" },
        { id: "px:dungeon:d88-crossbow-turret", label: "Crossbow Turret" },
        { id: "px:dungeon:d90-blood-basin", label: "Blood Basin" },
        { id: "px:dungeon:d94-torture-rack", label: "Torture Rack" },
        { id: "px:dungeon:d95-pillory-stocks", label: "Pillory Stocks" },
        { id: "px:dungeon:d96-shackled-wall-post", label: "Shackled Wall Post" },
        { id: "px:dungeon:d98-cursed-mirror", label: "Cursed Mirror" },
        { id: "px:dungeon:d103-crystal-prison-pod", label: "Crystal Prison Pod" },
        { id: "px:dungeon:d112-executioner-block", label: "Executioner Block" },
        { id: "px:dungeon:d113-goblin-barricade", label: "Goblin Barricade" },
        { id: "px:dungeon:d116-scroll-archive-rack", label: "Scroll Archive Rack" },
        { id: "px:dungeon:d120-crypt-table-autopsy", label: "Crypt Autopsy Table" },
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
        ...GROUND_DECAL_VARIANTS_BY_GENRE.dungeon,
      ];
    default:
      return [];
  }
}
