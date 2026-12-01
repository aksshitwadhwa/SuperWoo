<?php
/** Review rendering must load review media in one batched query, not two per review. */

define('ABSPATH', __DIR__ . '/');

$review_count = 200;
$get_posts_calls = 0;
$attachments = [
    // id => [owning comment, mime]
    501 => [3, 'image/jpeg'],
    502 => [3, 'video/mp4'],
    503 => [150, 'image/png'],
    504 => [999, 'image/jpeg'], // belongs to a review not on this product
];

function absint($value) { return abs((int) $value); }
function __($text, $domain = '') { return $text; }
function sanitize_text_field($value) { return trim((string) $value); }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function maybe_unserialize($value) { return $value; }
function esc_url_raw($value) { return (string) $value; }
function get_option($key) { return 'Y-m-d'; }
function mysql2date($format, $date) { return $date; }
function get_avatar_url($comment, $args) { return 'https://example.test/avatar.png'; }
function get_comment_meta($comment_id, $key = '', $single = false) { return '' === $key ? [] : ''; }
function wp_list_pluck($list, $field) { return array_map(static function ($item) use ($field) { return $item->$field; }, $list); }
function get_comments($args) {
    global $review_count;
    $comments = [];
    for ($i = 1; $i <= $review_count; $i++) {
        $comments[] = (object) [
            'comment_ID' => (string) $i,
            'comment_content' => 'Review ' . $i,
            'comment_author' => 'Customer ' . $i,
            'comment_date' => '2026-11-01 10:00:00',
            'comment_date_gmt' => '2026-11-01 04:30:00',
        ];
    }
    return $comments;
}
function get_posts($args) {
    global $get_posts_calls, $attachments;
    $get_posts_calls++;
    $wanted = isset($args['meta_query'][0]['value']) ? array_map('intval', $args['meta_query'][0]['value']) : [(int) ($args['meta_value'] ?? 0)];
    $out = [];
    foreach ($attachments as $id => $info) {
        if (in_array($info[0], $wanted, true)) {
            $out[] = empty($args['fields']) ? (object) ['ID' => $id, 'post_mime_type' => $info[1]] : $id;
        }
    }
    return $out;
}
function get_post_meta($post_id, $key, $single = false) {
    global $attachments;
    if ('_superwoo_review_comment_id' === $key) { return isset($attachments[$post_id]) ? (string) $attachments[$post_id][0] : ''; }
    return '';
}
function get_post_mime_type($id) { global $attachments; return $attachments[$id][1] ?? ''; }
function wp_get_attachment_image_url($id, $size) { return "https://example.test/{$id}-{$size}.jpg"; }
function wp_get_attachment_url($id) { return "https://example.test/{$id}.mp4"; }
function get_the_title($id) { return 'Video ' . $id; }
function check($condition, $message) { if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

require_once dirname(__DIR__) . '/includes/class-product-reviews.php';

$reviews_module = new SuperWoo_Product_Reviews();
$method = new ReflectionMethod($reviews_module, 'get_reviews');
$reviews = $method->invoke($reviews_module, 1);

check(count($reviews) === $review_count, 'not every review was rendered');
check(1 === $get_posts_calls, "review media used {$get_posts_calls} attachment queries for {$review_count} reviews (expected 1)");

$by_id = [];
foreach ($reviews as $review) { $by_id[$review['id']] = $review; }
check(1 === count($by_id[3]['images']) && 'https://example.test/501-woocommerce_thumbnail.jpg' === $by_id[3]['images'][0]['src'], 'review image missing after batching');
check(1 === count($by_id[3]['videos']) && 'https://example.test/502.mp4' === $by_id[3]['videos'][0]['src'], 'review video missing after batching');
check(1 === count($by_id[150]['images']) && empty($by_id[150]['videos']), 'second review media wrong after batching');
check(empty($by_id[4]['images']) && empty($by_id[4]['videos']), 'media leaked onto a review without uploads');

echo "PASS: {$review_count} reviews load media with one attachment query and keep per-review images and videos\n";
