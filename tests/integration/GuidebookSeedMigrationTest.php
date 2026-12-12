<?php

final class GuidebookSeedMigrationTest extends HearthwriteTestCase {
    public function test_migration_updates_only_the_published_unedited_v13_article(): void {
        require_once hw_tests_php_dir() . '/HearthWriteGuidebook.php';
        hw_guidebook_register();
        hw_guidebook_ensure_sections();
        hw_guidebook_load_seed();

        $defs = array_column(hw_guidebook_seed_defs(), null, 'slug');
        $def = $defs['creating-a-story'];
        $v13_body = '<p>Create Story walks you through the basics: title, synopsis, genres, tags, cover, and content warnings.</p>
<p>Publishing health will nudge you if something important is missing before you push hard for discovery.</p>
<p>Do not wait for impressive scores on day one. Write the next chapter; scores follow readers, and readers follow a story worth returning to.</p>';
        $id = self::factory()->post->create([
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'draft',
            'post_name' => $def['slug'],
            'post_title' => $def['title'],
            'post_excerpt' => $def['subtitle'],
            'post_content' => $v13_body,
            'menu_order' => $def['menu_order'],
        ]);
        wp_set_object_terms($id, [$def['section']], HW_GUIDE_SECTION_TAX);
        update_post_meta($id, 'hw_guide_audience', $def['audience']);
        update_post_meta($id, 'hw_guide_subtitle', $def['subtitle']);
        update_post_meta($id, 'hw_guide_feature_url', $def['feature_url']);
        update_post_meta($id, 'hw_guide_feature_label', $def['feature_label']);

        $this->assertTrue(hw_guidebook_migrate_v14());
        $this->assertSame($v13_body, get_post($id)->post_content);

        $edited = $v13_body . '<p>Editorial note.</p>';
        wp_update_post(['ID' => $id, 'post_status' => 'publish', 'post_content' => $edited]);
        $this->assertTrue(hw_guidebook_migrate_v14());
        $this->assertSame($edited, get_post($id)->post_content);

        wp_update_post(['ID' => $id, 'post_content' => $v13_body]);
        $this->assertTrue(hw_guidebook_migrate_v14());
        $this->assertSame($def['body'], get_post($id)->post_content);
    }
}
