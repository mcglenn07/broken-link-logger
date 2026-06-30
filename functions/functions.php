<?php

/**
 * Pure helper functions used throughout the plugin.
 *
 * Deliberately framework-independent (no calls to WordPress core functions,
 * aside from an optional wp_parse_url that falls back to PHP's own
 * parse_url when WordPress isn't loaded) so they can be unit-tested in
 * isolation — see tests/run-smoke-tests.php.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'BLL_TESTING' ) ) {
    exit;
}

/**
 * Normalize a request path/URL for stable grouping in the hits table.
 *
 * - Strips the scheme + host (we only ever store the path+query relative
 *   to the site, so the same broken link is grouped together regardless of
 *   how it was requested).
 * - Strips a configurable set of "noise" query args (utm_*, fbclid, etc.)
 *   so the same broken link isn't split into dozens of rows by tracking
 *   params.
 * - Collapses duplicate slashes and trims a trailing slash (except root).
 *
 * @param string   $url            Raw request URI or absolute URL.
 * @param string[] $ignored_params Query string keys to strip before grouping.
 * @return string Normalized path, always starting with "/".
 */
function bll_normalize_url( $url, $ignored_params = array() ) {
    $url = trim( (string) $url );

    if ( '' === $url ) {
        return '/';
    }

    $parts = bll_parse_url_safe( $url );
    $path  = isset( $parts['path'] ) ? $parts['path'] : '/';
    $query = isset( $parts['query'] ) ? $parts['query'] : '';

    if ( '' === $path ) {
        $path = '/';
    }

    $path = preg_replace( '#/+#', '/', $path );

    if ( '' !== $query ) {
        parse_str( $query, $query_args );
        foreach ( $ignored_params as $key ) {
            unset( $query_args[ $key ] );
        }
        foreach ( array_keys( $query_args ) as $key ) {
            if ( preg_match( '/^(utm_|fbclid$|gclid$|mc_eid$|mc_cid$)/i', $key ) ) {
                unset( $query_args[ $key ] );
            }
        }
        ksort( $query_args );
        $query = http_build_query( $query_args );
    }

    $normalized = $path;
    if ( '' !== $query ) {
        $normalized .= '?' . $query;
    }

    if ( '/' !== $normalized && '/' === substr( $normalized, -1 ) ) {
        $normalized = rtrim( $normalized, '/' );
    }

    return '' === $normalized ? '/' : $normalized;
}

/**
 * Minimal parse_url wrapper that prefers wp_parse_url() when WordPress is
 * loaded (it's more forgiving of odd input) but never fatals when it isn't.
 *
 * @param string $url URL to parse.
 * @return array Parsed components, possibly empty.
 */
function bll_parse_url_safe( $url ) {
    $parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
    return is_array( $parts ) ? $parts : array();
}

/**
 * Decide whether a hit should be ignored entirely (never logged).
 *
 * @param string   $path            Normalized request path.
 * @param string   $user_agent      Raw User-Agent header.
 * @param string[] $ignore_patterns Glob-ish patterns (supports "*" wildcard).
 * @param string[] $bot_substrings  Case-insensitive substrings identifying bot UAs.
 * @param bool     $ignore_bots     Whether bot UAs should be ignored.
 * @return bool
 */
function bll_should_ignore_hit( $path, $user_agent, $ignore_patterns = array(), $bot_substrings = array(), $ignore_bots = true ) {
    foreach ( $ignore_patterns as $pattern ) {
        $pattern = trim( (string) $pattern );
        if ( '' === $pattern ) {
            continue;
        }
        if ( bll_match_pattern( $pattern, $path ) ) {
            return true;
        }
    }

    if ( $ignore_bots && '' !== trim( (string) $user_agent ) ) {
        $ua = strtolower( $user_agent );
        foreach ( $bot_substrings as $needle ) {
            if ( '' !== $needle && false !== strpos( $ua, strtolower( $needle ) ) ) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Match a simple glob-style pattern ("*" wildcard only) against a path.
 *
 * @param string $pattern Pattern, e.g. "/wp-content/uploads/*" or "*.php".
 * @param string $path    Path to test.
 * @return bool
 */
function bll_match_pattern( $pattern, $path ) {
    $regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
    return 1 === preg_match( $regex, $path );
}

/**
 * Default list of known bot/crawler User-Agent substrings.
 *
 * Kept small and conservative — false positives are worse than missing a
 * couple of obscure crawlers, since this only affects what gets logged.
 *
 * @return string[]
 */
function bll_default_bot_substrings() {
    return array(
        'bot', 'spider', 'crawl', 'slurp', 'curl/', 'wget', 'python-requests',
        'facebookexternalhit', 'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot',
    );
}

/**
 * Build a CSV row (as a string) from an associative hit record, escaping
 * formula-injection characters per OWASP guidance for CSV export.
 *
 * @param array $fields Ordered list of cell values.
 * @return string CSV line, including trailing newline, CRLF terminated.
 */
function bll_csv_row( array $fields ) {
    $escaped = array_map(
        static function ( $value ) {
            $value = (string) $value;
            if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
                $value = "'" . $value;
            }
            if ( false !== strpbrk( $value, ",\"\n\r" ) ) {
                $value = '"' . str_replace( '"', '""', $value ) . '"';
            }
            return $value;
        },
        $fields
    );
    return implode( ',', $escaped ) . "\r\n";
}

/**
 * Validate that a redirect target is safe to store/use: must be either a
 * site-relative path starting with "/" or a full http(s) URL. Prevents
 * storing javascript:/data: URIs or protocol-relative open-redirects.
 *
 * @param string $target Proposed redirect target.
 * @return bool
 */
function bll_is_safe_redirect_target( $target ) {
    $target = trim( (string) $target );
    if ( '' === $target ) {
        return false;
    }
    if ( '/' === $target[0] && ( ! isset( $target[1] ) || '/' !== $target[1] ) ) {
        return true;
    }
    return (bool) preg_match( '#^https?://#i', $target );
}
