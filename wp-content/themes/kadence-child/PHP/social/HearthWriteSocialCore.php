<?php
/**
 * Social v2 core — first-class communities, posts, topic follows, feed helpers.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteSocialSchema.php';
require_once __DIR__ . '/HearthWriteSocialCommunities.php';
require_once __DIR__ . '/HearthWriteSocialPermissions.php';
require_once __DIR__ . '/HearthWriteSocialModeration.php';
require_once __DIR__ . '/HearthWriteSocialPromptsEvents.php';
