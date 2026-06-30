<?php

/**
 * Dependency-free smoke test runner for the framework-independent helper
 * functions in functions/functions.php. No PHPUnit/Brain Monkey required —
 * just plain `php tests/run-smoke-tests.php`. CI additionally runs a real
 * PHPUnit suite where network access to Packagist is available.
 */

define( 'BLL_TESTING', true );

require_once __DIR__ . '/../functions/functions.php';

$failures = 0;
$total    = 0;

/**
 * @param string $label
 * @param mixed  $actual
 * @param mixed  $expected
 */
function bll_assert_equals( $label, $actual, $expected ) {
    global $failures, $total;
    $total++;
    if ( $actual === $expected ) {
        echo "  ok - {$label}\n";
        return;
    }
    $failures++;
    echo "  FAIL - {$label}\n";
    echo '    expected: ' . var_export( $expected, true ) . "\n";
    echo '    actual:   ' . var_export( $actual, true ) . "\n";
}

/**
 * @param string $label
 * @param bool   $condition
 */
function bll_assert_true( $label, $condition ) {
    bll_assert_equals( $label, (bool) $condition, true );
}

/**
 * @param string $label
 * @param bool   $condition
 */
function bll_assert_false( $label, $condition ) {
    bll_assert_equals( $label, (bool) $condition, false );
}

echo "bll_normalize_url()\n";
bll_assert_equals( 'plain path is unchanged', bll_normalize_url( '/about-us' ), '/about-us' );
bll_assert_equals( 'empty string becomes root', bll_normalize_url( '' ), '/' );
bll_assert_equals( 'collapses duplicate slashes', bll_normalize_url( '/foo//bar' ), '/foo/bar' );
bll_assert_equals( 'trims trailing slash (non-root)', bll_normalize_url( '/foo/' ), '/foo' );
bll_assert_equals( 'keeps root as-is', bll_normalize_url( '/' ), '/' );
bll_assert_equals( 'strips utm_* params', bll_normalize_url( '/page?utm_source=fb&id=5' ), '/page?id=5' );
bll_assert_equals( 'strips fbclid', bll_normalize_url( '/page?fbclid=abc&id=5' ), '/page?id=5' );
bll_assert_equals( 'strips custom ignored param', bll_normalize_url( '/page?id=5&session=xyz', array( 'session' ) ), '/page?id=5' );
bll_assert_equals( 'sorts remaining query keys', bll_normalize_url( '/page?b=2&a=1' ), '/page?a=1&b=2' );
bll_assert_equals( 'strips scheme+host', bll_normalize_url( 'https://example.com/missing' ), '/missing' );

echo "\nbll_match_pattern()\n";
bll_assert_true( 'wildcard suffix matches', bll_match_pattern( '/wp-content/uploads/*', '/wp-content/uploads/2024/img.png' ) );
bll_assert_true( 'wildcard extension matches', bll_match_pattern( '*.map', '/assets/app.js.map' ) );
bll_assert_false( 'non-matching pattern', bll_match_pattern( '/wp-content/uploads/*', '/about-us' ) );
bll_assert_true( 'exact match, no wildcard', bll_match_pattern( '/favicon.ico', '/favicon.ico' ) );

echo "\nbll_should_ignore_hit()\n";
bll_assert_true(
    'ignored by pattern',
    bll_should_ignore_hit( '/wp-content/uploads/x.png', 'Mozilla/5.0', array( '/wp-content/uploads/*' ), array(), false )
);
bll_assert_true(
    'ignored by bot user-agent',
    bll_should_ignore_hit( '/some-page', 'Googlebot/2.1', array(), array( 'bot' ), true )
);
bll_assert_false(
    'bot ignoring disabled',
    bll_should_ignore_hit( '/some-page', 'Googlebot/2.1', array(), array( 'bot' ), false )
);
bll_assert_false(
    'real visitor on real page is not ignored',
    bll_should_ignore_hit( '/some-page', 'Mozilla/5.0', array( '/wp-content/uploads/*' ), array( 'bot' ), true )
);

echo "\nbll_default_bot_substrings()\n";
bll_assert_true( 'returns a non-empty array', count( bll_default_bot_substrings() ) > 0 );
bll_assert_true( 'contains "bot"', in_array( 'bot', bll_default_bot_substrings(), true ) );

echo "\nbll_csv_row()\n";
bll_assert_equals( 'simple row', bll_csv_row( array( 'a', 'b', 'c' ) ), "a,b,c\r\n" );
bll_assert_equals( 'quotes a field containing a comma', bll_csv_row( array( 'a,b', 'c' ) ), "\"a,b\",c\r\n" );
bll_assert_equals( 'escapes embedded quotes', bll_csv_row( array( 'say "hi"' ) ), "\"say \"\"hi\"\"\"\r\n" );
bll_assert_equals( 'neutralizes formula-injection prefix "="', bll_csv_row( array( '=SUM(A1:A2)' ) ), "'=SUM(A1:A2)\r\n" );
bll_assert_equals( 'neutralizes formula-injection prefix "+"', bll_csv_row( array( '+1' ) ), "'+1\r\n" );
bll_assert_equals( 'neutralizes formula-injection prefix "-"', bll_csv_row( array( '-1' ) ), "'-1\r\n" );
bll_assert_equals( 'neutralizes formula-injection prefix "@"', bll_csv_row( array( '@cmd' ) ), "'@cmd\r\n" );

echo "\nbll_is_safe_redirect_target()\n";
bll_assert_true( 'site-relative path is safe', bll_is_safe_redirect_target( '/new-page' ) );
bll_assert_true( 'https URL is safe', bll_is_safe_redirect_target( 'https://example.com/page' ) );
bll_assert_true( 'http URL is safe', bll_is_safe_redirect_target( 'http://example.com/page' ) );
bll_assert_false( 'protocol-relative URL is unsafe', bll_is_safe_redirect_target( '//evil.com/phish' ) );
bll_assert_false( 'javascript: URI is unsafe', bll_is_safe_redirect_target( 'javascript:alert(1)' ) );
bll_assert_false( 'bare domain without scheme is unsafe', bll_is_safe_redirect_target( 'example.com' ) );
bll_assert_false( 'empty string is unsafe', bll_is_safe_redirect_target( '' ) );
bll_assert_false( 'whitespace-only string is unsafe', bll_is_safe_redirect_target( '   ' ) );

echo "\n----------------------------------------\n";
echo "{$total} assertions, " . ( $total - $failures ) . " passed, {$failures} failed.\n";

exit( $failures > 0 ? 1 : 0 );
