<?php
/**
 * Pure JSON-LD schema builders split from HearthWriteStructuredData.php.
 *
 * @package Kadence_Child
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_sd_build_organization_schema')) {
    /**
     * @param array{name:string,url:string,logo?:string,same_as?:list<string>} $data
     * @return array<string,mixed>
     */
    function hw_sd_build_organization_schema(array $data): array {
        $home = rtrim((string) ($data['url'] ?? ''), '/') . '/';
        $org = [
            '@type' => 'Organization',
            '@id' => $home . '#organization',
            'name' => (string) ($data['name'] ?? 'HearthWrite'),
            'url' => $home,
        ];
        $logo = trim((string) ($data['logo'] ?? ''));
        if ($logo !== '') {
            $org['logo'] = [
                '@type' => 'ImageObject',
                'url' => $logo,
            ];
        }
        $same_as = [];
        foreach ((array) ($data['same_as'] ?? []) as $u) {
            $u = trim((string) $u);
            if ($u !== '') {
                $same_as[] = $u;
            }
        }
        if (!empty($same_as)) {
            $org['sameAs'] = array_values(array_unique($same_as));
        }
        return $org;
    }
}

if (!function_exists('hw_sd_build_website_schema')) {
    /**
     * @param array{name:string,url:string,search_target?:string,language?:string} $data
     * @return array<string,mixed>
     */
    function hw_sd_build_website_schema(array $data): array {
        $home = rtrim((string) ($data['url'] ?? ''), '/') . '/';
        $target = trim((string) ($data['search_target'] ?? ''));
        if ($target === '') {
            $target = $home . 'explore/?search={search_term_string}';
        }
        return [
            '@type' => 'WebSite',
            '@id' => $home . '#website',
            'name' => (string) ($data['name'] ?? 'HearthWrite'),
            'url' => $home,
            'inLanguage' => (string) ($data['language'] ?? 'en-US'),
            'publisher' => [
                '@id' => $home . '#organization',
            ],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $target,
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }
}

if (!function_exists('hw_sd_build_breadcrumb_schema')) {
    /**
     * @param list<array{name:string,url:string}> $crumbs
     * @return array<string,mixed>|null
     */
    function hw_sd_build_breadcrumb_schema(array $crumbs): ?array {
        $items = [];
        $pos = 1;
        foreach ($crumbs as $crumb) {
            $name = trim((string) ($crumb['name'] ?? ''));
            $url = trim((string) ($crumb['url'] ?? ''));
            if ($name === '' || $url === '') {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $name,
                'item' => $url,
            ];
        }
        if (empty($items)) {
            return null;
        }
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }
}

if (!function_exists('hw_sd_map_content_rating')) {
    function hw_sd_map_content_rating(string $raw): string {
        $key = strtolower(trim($raw));
        $map = [
            'everyone' => 'Everyone',
            'all' => 'Everyone',
            'teen' => 'Teen',
            'mature' => 'Mature',
            'explicit' => 'Adult',
            'adult' => 'Adult',
        ];
        return $map[$key] ?? ($raw !== '' ? ucfirst($key) : '');
    }
}

if (!function_exists('hw_sd_build_book_schema')) {
    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    function hw_sd_build_book_schema(array $data): array {
        $url = (string) ($data['url'] ?? '');
        $author = [
            '@type' => 'Person',
            'name' => (string) ($data['author_name'] ?? ''),
        ];
        if (!empty($data['author_url'])) {
            $author['url'] = (string) $data['author_url'];
        }

        $book = [
            '@type' => 'Book',
            '@id' => $url . '#book',
            'name' => (string) ($data['name'] ?? ''),
            'url' => $url,
            'bookFormat' => 'https://schema.org/EBook',
            'inLanguage' => (string) ($data['language'] ?? 'en-US'),
            'isAccessibleForFree' => array_key_exists('is_accessible_for_free', $data)
                ? (bool) $data['is_accessible_for_free']
                : true,
            'author' => $author,
        ];

        if (!empty($data['date_published'])) {
            $book['datePublished'] = (string) $data['date_published'];
        }
        if (!empty($data['date_modified'])) {
            $book['dateModified'] = (string) $data['date_modified'];
        }
        if (!empty($data['description'])) {
            $book['description'] = (string) $data['description'];
        }
        if (!empty($data['image'])) {
            $book['image'] = (string) $data['image'];
        }
        if (!empty($data['genres']) && is_array($data['genres'])) {
            $book['genre'] = array_values(array_map('strval', $data['genres']));
        }
        if (!empty($data['keywords'])) {
            $book['keywords'] = is_array($data['keywords'])
                ? implode(', ', array_values(array_filter(array_map('strval', $data['keywords']))))
                : (string) $data['keywords'];
        }
        if (!empty($data['publisher']) && is_array($data['publisher'])) {
            $book['publisher'] = $data['publisher'];
        }
        if (!empty($data['creative_work_status'])) {
            $book['creativeWorkStatus'] = (string) $data['creative_work_status'];
        }
        if (!empty($data['content_rating'])) {
            $mapped = hw_sd_map_content_rating((string) $data['content_rating']);
            if ($mapped !== '') {
                $book['contentRating'] = $mapped;
            }
        }
        $rating_val = (float) ($data['rating_value'] ?? 0);
        $rating_cnt = max(0, (int) ($data['rating_count'] ?? 0));
        if ($rating_val > 0 && $rating_cnt > 0) {
            $book['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round($rating_val, 2),
                'ratingCount' => $rating_cnt,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        return $book;
    }
}

if (!function_exists('hw_sd_build_chapter_schema')) {
    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    function hw_sd_build_chapter_schema(array $data): array {
        $url = (string) ($data['url'] ?? '');
        $title = (string) ($data['name'] ?? '');
        $is_gated = !empty($data['is_gated']);

        $chapter = [
            '@type' => ['Article', 'Chapter'],
            '@id' => $url . '#chapter',
            'name' => $title,
            'headline' => $title,
            'url' => $url,
            'inLanguage' => (string) ($data['language'] ?? 'en-US'),
            'isAccessibleForFree' => !$is_gated,
        ];

        if (!empty($data['date_published'])) {
            $chapter['datePublished'] = (string) $data['date_published'];
        }
        if (!empty($data['date_modified'])) {
            $chapter['dateModified'] = (string) $data['date_modified'];
        }
        if (!empty($data['author_name'])) {
            $author = [
                '@type' => 'Person',
                'name' => (string) $data['author_name'],
            ];
            if (!empty($data['author_url'])) {
                $author['url'] = (string) $data['author_url'];
            }
            $chapter['author'] = $author;
        }
        $word_count = (int) ($data['word_count'] ?? 0);
        if ($word_count > 0) {
            $chapter['wordCount'] = $word_count;
        }
        if (!empty($data['image'])) {
            $chapter['image'] = (string) $data['image'];
        }
        if (!empty($data['publisher']) && is_array($data['publisher'])) {
            $chapter['publisher'] = $data['publisher'];
        }
        if (!empty($data['story_url']) && !empty($data['story_name'])) {
            $chapter['isPartOf'] = [
                '@type' => 'Book',
                '@id' => (string) $data['story_url'] . '#book',
                'name' => (string) $data['story_name'],
                'url' => (string) $data['story_url'],
            ];
        }
        $position = (int) ($data['position'] ?? 0);
        if ($position > 0) {
            $chapter['position'] = $position;
        }
        if ($is_gated) {
            $chapter['hasPart'] = [
                [
                    '@type' => 'WebPageElement',
                    'isAccessibleForFree' => false,
                    'cssSelector' => '.hw-chapter-paywall, .hw-chapter-body',
                ],
            ];
        }

        return $chapter;
    }
}

if (!function_exists('hw_sd_build_item_list_schema')) {
    /**
     * @param string                              $name
     * @param string                              $url
     * @param list<array{name:string,url:string}> $entries
     * @param string                              $description
     * @return array<string,mixed>|null
     */
    function hw_sd_build_item_list_schema(string $name, string $url, array $entries, string $description = ''): ?array {
        $elements = [];
        $pos = 1;
        foreach ($entries as $entry) {
            $item_name = trim((string) ($entry['name'] ?? ''));
            $item_url = trim((string) ($entry['url'] ?? ''));
            if ($item_name === '' || $item_url === '') {
                continue;
            }
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $item_name,
                'url' => $item_url,
            ];
        }
        if (empty($elements)) {
            return null;
        }
        $schema = [
            '@type' => 'ItemList',
            'name' => $name,
            'url' => $url,
            'numberOfItems' => count($elements),
            'itemListElement' => $elements,
        ];
        if ($description !== '') {
            $schema['description'] = $description;
        }
        return $schema;
    }
}

if (!function_exists('hw_sd_build_profile_schema')) {
    /**
     * Returns null when $is_public is false so private/registered profiles never leak.
     *
     * @param array{url:string,name:string,alternate_name?:string,description?:string,image?:string,is_public:bool} $data
     * @return array<string,mixed>|null
     */
    function hw_sd_build_profile_schema(array $data): ?array {
        if (empty($data['is_public'])) {
            return null;
        }
        $url = trim((string) ($data['url'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($url === '' || $name === '') {
            return null;
        }
        $person = [
            '@type' => 'Person',
            '@id' => $url . '#person',
            'name' => $name,
            'url' => $url,
        ];
        if (!empty($data['alternate_name'])) {
            $person['alternateName'] = (string) $data['alternate_name'];
        }
        if (!empty($data['description'])) {
            $person['description'] = (string) $data['description'];
        }
        if (!empty($data['image'])) {
            $person['image'] = (string) $data['image'];
        }
        return [
            '@type' => 'ProfilePage',
            '@id' => $url . '#profilepage',
            'url' => $url,
            'name' => $name,
            'mainEntity' => $person,
        ];
    }
}

if (!function_exists('hw_sd_build_book_series_schema')) {
    /**
     * Build Schema.org BookSeries JSON-LD for /series/{slug}/.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    function hw_sd_build_book_series_schema(array $data): array {
        $url = trim((string) ($data['url'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'BookSeries',
            '@id' => $url . '#series',
            'name' => $name,
            'url' => $url,
        ];
        if (!empty($data['description'])) {
            $schema['description'] = (string) $data['description'];
        }
        if (!empty($data['image'])) {
            $schema['image'] = (string) $data['image'];
        }
        if (!empty($data['author_name'])) {
            $author = [
                '@type' => 'Person',
                'name' => (string) $data['author_name'],
            ];
            if (!empty($data['author_url'])) {
                $author['url'] = (string) $data['author_url'];
            }
            $schema['author'] = $author;
        }
        if (!empty($data['status'])) {
            $schema['creativeWorkStatus'] = ucfirst(sanitize_key((string) $data['status']));
        }

        $parts = [];
        $pos = 1;
        foreach ((array) ($data['books'] ?? []) as $book) {
            if (!is_array($book)) {
                continue;
            }
            $bname = trim((string) ($book['title'] ?? ($book['name'] ?? '')));
            $burl = trim((string) ($book['url'] ?? ''));
            if ($bname === '' || $burl === '') {
                continue;
            }
            $parts[] = [
                '@type' => 'Book',
                'position' => max(1, (int) ($book['book_order'] ?? $pos)),
                'name' => $bname,
                'url' => $burl,
            ];
            $pos++;
        }
        if ($parts !== []) {
            $schema['numberOfItems'] = count($parts);
            $schema['hasPart'] = $parts;
        }

        return $schema;
    }
}
