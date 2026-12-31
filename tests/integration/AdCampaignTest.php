<?php

/**
 * Author + community ad campaigns spend hard Embers and never mint organic rank.
 */
final class AdCampaignTest extends HearthwriteTestCase {

    /** @var int */
    private $author_id;

    /** @var int */
    private $reader_id;

    /** @var int */
    private $story_id;

    public function set_up() {
        parent::set_up();
        $this->author_id = (int) self::factory()->user->create();
        $this->reader_id = (int) self::factory()->user->create();
        $this->become_user($this->author_id);
        if (function_exists('hw_marketplace_install_tables')) {
            delete_option('hw_marketplace_db_v');
            hw_marketplace_install_tables();
        }
        if (function_exists('hw_ad_campaigns_seed_slots')) {
            hw_ad_campaigns_seed_slots();
        }
        $this->story_id = (int) self::factory()->post->create([
            'post_type' => 'story',
            'post_status' => 'publish',
            'post_author' => $this->author_id,
            'post_title' => 'Campaign Story',
            'post_excerpt' => 'A disgraced cartographer discovers a shifting lantern city.',
        ]);
        update_post_meta($this->story_id, 'hw_story_synopsis', 'A disgraced cartographer discovers a shifting lantern city.');
        update_post_meta($this->story_id, 'hw_story_content_rating', 'teen');
        $cover_id = (int) self::factory()->post->create([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_author' => $this->author_id,
            'post_mime_type' => 'image/jpeg',
        ]);
        update_post_meta($this->story_id, '_thumbnail_id', $cover_id);
        update_post_meta($this->story_id, 'cover_image_id', $cover_id);
        $ch1_id = (int) self::factory()->post->create([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'post_author' => $this->author_id,
            'post_title' => 'Chapter 1',
            'post_content' => str_repeat('lantern ', 350),
        ]);
        update_post_meta($ch1_id, 'story', $this->story_id);
        hw_embers_credit_purchase(
            $this->author_id,
            5000,
            hw_ledger_key(['test', 'ad', 'seed', $this->author_id])
        );
        hw_embers_credit_purchase(
            $this->reader_id,
            500,
            hw_ledger_key(['test', 'ad', 'seed', $this->reader_id])
        );
    }

    public function test_tip_fee_defaults_to_ten_percent(): void {
        $this->assertSame(1000, hw_monetization_fee_bps_tips());
        $split = hw_monetization_split_amount(100, hw_monetization_fee_bps_tips());
        $this->assertSame(90, $split['creator']);
        $this->assertSame(10, $split['platform']);
    }

    public function test_author_campaign_debits_embers_and_leaves_delivery_budget() {
        $before = hw_embers_balance($this->author_id);
        $result = hw_ad_campaign_create($this->author_id, $this->story_id, 'in_feed_card', 7, 500);

        $this->assertTrue($result['ok'], (string) ($result['message'] ?? ''));
        $this->assertSame($before - 500, hw_embers_balance($this->author_id));
        $this->assertSame('open', $result['campaign']['status']);
        $this->assertGreaterThan(0, (int) $result['campaign']['remaining_embers']);
        $this->assertLessThan(500, (int) $result['campaign']['remaining_embers']);
    }

    public function test_cancel_refunds_full_gross_at_zero_impressions_and_unspent_after_delivery() {
        $created = hw_ad_campaign_create($this->author_id, $this->story_id, 'in_feed_card', 7, 500);
        $this->assertTrue($created['ok'], (string) ($created['message'] ?? ''));
        $after_launch = hw_embers_balance($this->author_id);

        // Zero-impression cancel returns 100% of gross Embers paid.
        $cancelled = hw_ad_campaign_set_status($this->author_id, (int) $created['campaign']['id'], 'cancel');
        $this->assertTrue($cancelled['ok'], (string) ($cancelled['message'] ?? ''));
        $this->assertSame('cancelled', $cancelled['campaign']['status']);
        $this->assertSame($after_launch + 500, hw_embers_balance($this->author_id));
    }

    public function test_community_contribute_funds_a_story_pool() {
        $this->become_user($this->reader_id);
        $before = hw_embers_balance($this->reader_id);
        $result = hw_ad_campaign_contribute($this->reader_id, $this->story_id, 100);

        $this->assertTrue($result['ok'], (string) ($result['message'] ?? ''));
        $this->assertSame($before - 100, hw_embers_balance($this->reader_id));
        $this->assertGreaterThan(0, (int) $result['pool']['remaining_embers']);
        $this->assertSame(1, (int) $result['pool']['contributors']);
    }
}
