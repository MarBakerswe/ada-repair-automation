<?php
/**
 * Patch Engine — previews diffs and writes accepted fix files to the child theme.
 *
 * v3.1: Organized file structure under /ada-repair/:
 *   - style-overrides.css    (all CSS fixes)
 *   - aria-enhancements.js   (all JS/ARIA fixes)
 *   - template-overrides.php (all PHP/template fixes)
 *
 * Scope-aware routing: theme → component → plugin → instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Patch_Engine {

    /** v3.1 file names. */
    const FILE_CSS = 'style-overrides.css';
    const FILE_JS  = 'aria-enhancements.js';
    const FILE_PHP = 'template-overrides.php';

    /** Legacy file names (for migration). */
    const LEGACY_CSS = 'accessibility-fixes.css';
    const LEGACY_JS  = 'accessibility-fixes.js';
    const LEGACY_PHP = 'php-fixes.php';

    /** Scope priority order (lower = higher priority). */
    const SCOPE_PRIORITY = array(
        'theme'     => 1,
        'global'    => 1,
        'component' => 2,
        'template'  => 2,
        'plugin'    => 3,
        'instance'  => 4,
    );

    private $run_id;
    private $plan;
    private $pattern_decisions;
    private $scope_recommendations;
    private $repair_hints;

    public function __construct( $run_id ) {
        $this->run_id               = $run_id;
        $this->plan                 = get_post_meta( $run_id, '_ara_fix_plan', true );
        $this->pattern_decisions    = get_post_meta( $run_id, '_ara_pattern_decisions', true );
        $this->scope_recommendations = get_post_meta( $run_id, '_ara_fix_scope_recommendations', true );
        $this->repair_hints         = get_post_meta( $run_id, '_ara_repair_hints', true );
    }

    /**
     * Build a preview of all changes (diffs) without writing anything.
     *
     * v3.1: Uses new file names, routes by scope, respects pattern decisions.
     *
     * @return array|WP_Error
     */
    public function preview() {
        if ( empty( $this->plan ) || empty( $this->plan['accepted'] ) ) {
            return new WP_Error( 'no_plan', __( 'No fix plan found. Generate a plan first.', 'ada-repair' ) );
        }

        $repair_dir = ARA_Child_Theme::get_repair_dir();
        if ( is_wp_error( $repair_dir ) ) {
            return $repair_dir;
        }

        // Filter fixes through pattern decisions (if automation data exists).
        $accepted_fixes = $this->filter_by_pattern_decisions( $this->plan['accepted'] );

        // Reject placeholder / empty / invalid fixes before they reach the merge step.
        $accepted_fixes = $this->filter_invalid_fixes( $accepted_fixes );

        if ( empty( $accepted_fixes ) ) {
            return new WP_Error( 'no_valid_fixes', __( 'All fixes were rejected as invalid (placeholder stubs, empty code, or low confidence). The AI needs to generate better fixes.', 'ada-repair' ) );
        }

        // Sort fixes by scope priority: theme → component → plugin → instance.
        $accepted_fixes = $this->sort_by_scope_priority( $accepted_fixes );

        $css_fixes = $this->collect_by_type_from( $accepted_fixes, 'css' );
        $js_fixes  = $this->collect_by_type_from( $accepted_fixes, 'js' );
        $php_fixes = $this->collect_by_type_from( $accepted_fixes, 'php' );

        $diffs = array();

        if ( ! empty( $css_fixes ) ) {
            $new_content = $this->merge_css( $css_fixes );
            $old_path    = $repair_dir . '/' . self::FILE_CSS;
            // Check legacy path as fallback.
            if ( ! file_exists( $old_path ) && file_exists( $repair_dir . '/' . self::LEGACY_CSS ) ) {
                $old_path = $repair_dir . '/' . self::LEGACY_CSS;
            }
            $old_content = file_exists( $old_path ) ? file_get_contents( $old_path ) : ''; // phpcs:ignore
            $diffs[]     = array(
                'file'    => 'ada-repair/' . self::FILE_CSS,
                'type'    => 'css',
                'old'     => $old_content,
                'new'     => $new_content,
                'changes' => count( $css_fixes ),
                'is_new'  => empty( $old_content ),
                'scopes'  => $this->extract_scopes( $css_fixes ),
            );
        }

        if ( ! empty( $js_fixes ) ) {
            $new_content = $this->merge_js( $js_fixes );
            $old_path    = $repair_dir . '/' . self::FILE_JS;
            if ( ! file_exists( $old_path ) && file_exists( $repair_dir . '/' . self::LEGACY_JS ) ) {
                $old_path = $repair_dir . '/' . self::LEGACY_JS;
            }
            $old_content = file_exists( $old_path ) ? file_get_contents( $old_path ) : ''; // phpcs:ignore
            $diffs[]     = array(
                'file'    => 'ada-repair/' . self::FILE_JS,
                'type'    => 'js',
                'old'     => $old_content,
                'new'     => $new_content,
                'changes' => count( $js_fixes ),
                'is_new'  => empty( $old_content ),
                'scopes'  => $this->extract_scopes( $js_fixes ),
            );
        }

        if ( ! empty( $php_fixes ) ) {
            $new_content = $this->merge_php( $php_fixes );
            $old_path    = $repair_dir . '/' . self::FILE_PHP;
            if ( ! file_exists( $old_path ) && file_exists( $repair_dir . '/' . self::LEGACY_PHP ) ) {
                $old_path = $repair_dir . '/' . self::LEGACY_PHP;
            }
            $old_content = file_exists( $old_path ) ? file_get_contents( $old_path ) : ''; // phpcs:ignore
            $diffs[]     = array(
                'file'    => 'ada-repair/' . self::FILE_PHP,
                'type'    => 'php',
                'old'     => $old_content,
                'new'     => $new_content,
                'changes' => count( $php_fixes ),
                'is_new'  => empty( $old_content ),
                'scopes'  => $this->extract_scopes( $php_fixes ),
            );
        }

        return $diffs;
    }

    /**
     * Apply fixes — verify permissions, create rollback, then write files.
     *
     * v3.1: Writes to new file names, migrates legacy files, validates
     * file permissions per-file before write.
     *
     * @return array|WP_Error
     */
    public function apply() {
        // Permission check before anything else.
        $write_test = ARA_Child_Theme::test_write_access();
        if ( ! $write_test['success'] ) {
            return new WP_Error( 'no_write_access', sprintf(
                /* translators: %s: error details */
                __( 'Cannot apply fixes: %s — Please fix file permissions and try again.', 'ada-repair' ),
                $write_test['message']
            ) );
        }

        $diffs = $this->preview();
        if ( is_wp_error( $diffs ) ) {
            return $diffs;
        }

        if ( empty( $diffs ) ) {
            return new WP_Error( 'no_changes', __( 'No changes to apply.', 'ada-repair' ) );
        }

        $repair_dir = ARA_Child_Theme::ensure_repair_dir();
        if ( is_wp_error( $repair_dir ) ) {
            return $repair_dir;
        }

        // Migrate legacy files before writing (rename old → new).
        $this->migrate_legacy_files( $repair_dir );

        // Create rollback BEFORE writing.
        $rollback = new ARA_Rollback( $this->run_id );
        $snapshot = $rollback->create_snapshot( $diffs );
        if ( is_wp_error( $snapshot ) ) {
            return $snapshot;
        }

        // Validate each target file is writable before writing any.
        $child_dir = ARA_Child_Theme::get_child_theme_dir();
        if ( is_wp_error( $child_dir ) ) {
            return $child_dir;
        }

        foreach ( $diffs as $diff ) {
            $target = trailingslashit( $child_dir ) . $diff['file'];
            $dir    = dirname( $target );
            if ( file_exists( $target ) && ! is_writable( $target ) ) {
                return new WP_Error( 'file_not_writable', sprintf(
                    /* translators: %s: file path */
                    __( 'File is not writable: %s — Check file permissions.', 'ada-repair' ),
                    $diff['file']
                ) );
            }
            if ( is_dir( $dir ) && ! is_writable( $dir ) ) {
                return new WP_Error( 'dir_not_writable', sprintf(
                    /* translators: %s: directory path */
                    __( 'Directory is not writable: %s — Check permissions.', 'ada-repair' ),
                    $dir
                ) );
            }
        }

        // Write each file.
        $written = array();
        foreach ( $diffs as $diff ) {
            $target = trailingslashit( $child_dir ) . $diff['file'];
            $result = ARA_Child_Theme::write_file( $target, $diff['new'] );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            $written[] = array(
                'file'    => $diff['file'],
                'type'    => $diff['type'],
                'is_new'  => ! empty( $diff['is_new'] ),
                'changes' => $diff['changes'],
                'scopes'  => isset( $diff['scopes'] ) ? $diff['scopes'] : array(),
            );
        }

        // Ensure loader in functions.php.
        $loader = ARA_Child_Theme::ensure_loader();
        if ( is_wp_error( $loader ) ) {
            return $loader;
        }

        // Save diff files for reference.
        $run_dir = ARA_Child_Theme::get_run_dir( $this->run_id );
        if ( ! is_wp_error( $run_dir ) ) {
            foreach ( $diffs as $diff ) {
                $diff_name = str_replace( '/', '-', $diff['file'] ) . '.diff.txt';
                $diff_text = "--- OLD: {$diff['file']}\n+++ NEW: {$diff['file']}\n\n";
                $diff_text .= "Old content:\n{$diff['old']}\n\n---\n\nNew content:\n{$diff['new']}";
                ARA_Child_Theme::write_file( $run_dir . '/diffs/' . $diff_name, $diff_text );
            }

            // Save applied manifest with scope + file details.
            $manifest = array(
                'applied_at'   => current_time( 'mysql' ),
                'version'      => '3.1.0',
                'files'        => $written,
                'fix_count'    => count( $this->plan['accepted'] ),
                'scope_counts' => $this->count_scopes( $this->plan['accepted'] ),
                'file_map'     => array(
                    'css' => self::FILE_CSS,
                    'js'  => self::FILE_JS,
                    'php' => self::FILE_PHP,
                ),
            );
            ARA_Child_Theme::write_file(
                $run_dir . '/applied.json',
                wp_json_encode( $manifest, JSON_PRETTY_PRINT )
            );
        }

        // Update status — pending verification until VVL confirms visual health.
        $file_names = wp_list_pluck( $written, 'file' );
        update_post_meta( $this->run_id, '_ara_status', 'applied_pending_verification' );
        update_post_meta( $this->run_id, '_ara_applied_at', current_time( 'mysql' ) );
        update_post_meta( $this->run_id, '_ara_applied_files', $file_names );
        update_post_meta( $this->run_id, '_ara_verification_status', 'pending' );

        return array(
            'files'     => $written,
            'fix_count' => count( $this->plan['accepted'] ),
            'message'   => sprintf(
                /* translators: 1: fix count, 2: file count */
                __( 'Applied %1$d fixes across %2$d files.', 'ada-repair' ),
                count( $this->plan['accepted'] ),
                count( $written )
            ),
        );
    }

    /* ── Scope & Pattern Decision Filtering ────────────────────── */

    /**
     * Filter accepted fixes through pattern decisions.
     *
     * If pattern decisions exist from the Review Patterns step,
     * only include fixes whose pattern was approved.
     *
     * @param  array $fixes All accepted fixes.
     * @return array Filtered fixes.
     */
    private function filter_by_pattern_decisions( $fixes ) {
        if ( empty( $this->pattern_decisions ) || ! is_array( $this->pattern_decisions ) ) {
            return $fixes; // No decisions — pass all through.
        }

        return array_values( array_filter( $fixes, function( $fix ) {
            // If fix has a pattern_id, check it was approved.
            if ( ! empty( $fix['pattern_id'] ) ) {
                $decision = isset( $this->pattern_decisions[ $fix['pattern_id'] ] )
                    ? $this->pattern_decisions[ $fix['pattern_id'] ]
                    : null;

                if ( $decision ) {
                    if ( 'skip' === $decision['action'] ) {
                        return false; // Pattern was skipped — exclude fix.
                    }
                    // Apply scope override if set.
                    if ( ! empty( $decision['override_scope'] ) && $decision['override_scope'] !== ( $fix['scope'] ?? '' ) ) {
                        $fix['scope']          = $decision['override_scope'];
                        $fix['scope_override'] = true;
                    }
                }
            }
            return true;
        } ) );
    }

    /**
     * Reject placeholder, empty, or invalid fixes before they get written.
     *
     * Catches:
     *  - Fixes with empty or whitespace-only code.
     *  - Fixes whose code is just a placeholder comment (e.g. "/* Apply fix per repair hint *​/").
     *  - Fixes with invalid CSS selectors (e.g. "#f-*").
     *  - Fixes with confidence below 0.5.
     *
     * @param  array $fixes Array of fix objects.
     * @return array Valid fixes only.
     */
    private function filter_invalid_fixes( $fixes ) {
        $valid   = array();
        $rejected = array();

        foreach ( $fixes as $fix ) {
            $code = isset( $fix['code'] ) ? trim( $fix['code'] ) : '';

            // 1. Reject empty code.
            if ( empty( $code ) ) {
                $rejected[] = ( $fix['finding_id'] ?? 'unknown' ) . ' — empty code';
                continue;
            }

            // 2. Reject placeholder-only code (only contains comments, no real CSS/JS/PHP).
            $stripped = preg_replace( '#/\*.*?\*/#s', '', $code );    // Remove block comments.
            $stripped = preg_replace( '#//.*$#m', '', $stripped );     // Remove line comments.
            $stripped = trim( $stripped );
            if ( empty( $stripped ) ) {
                $rejected[] = ( $fix['finding_id'] ?? 'unknown' ) . ' — placeholder comment only';
                continue;
            }

            // 3. Reject known placeholder text patterns.
            $placeholder_patterns = array(
                'Apply fix per repair hint',
                'TODO',
                'FIXME',
                'placeholder',
            );
            $is_placeholder = false;
            foreach ( $placeholder_patterns as $pattern ) {
                if ( stripos( $code, $pattern ) !== false && strlen( $stripped ) < 40 ) {
                    $is_placeholder = true;
                    break;
                }
            }
            if ( $is_placeholder ) {
                $rejected[] = ( $fix['finding_id'] ?? 'unknown' ) . ' — contains placeholder text';
                continue;
            }

            // 4. Reject CSS with wildcard-in-selector (e.g. "#f-*" — invalid CSS).
            $fix_type = isset( $fix['fix_type'] ) ? $fix['fix_type'] : '';
            if ( 'css' === $fix_type ) {
                // Look for selectors containing * not preceded by a space (which would be universal selector).
                if ( preg_match( '/#[a-zA-Z0-9_-]+\*/', $code ) ) {
                    $rejected[] = ( $fix['finding_id'] ?? 'unknown' ) . ' — invalid wildcard in CSS selector';
                    continue;
                }
            }

            // 5. Reject fixes with confidence below 0.5.
            $confidence = isset( $fix['confidence'] ) ? (float) $fix['confidence'] : 1.0;
            if ( $confidence < 0.5 ) {
                $rejected[] = ( $fix['finding_id'] ?? 'unknown' ) . ' — low confidence (' . $confidence . ')';
                continue;
            }

            $valid[] = $fix;
        }

        // Log rejected fixes for debugging.
        if ( ! empty( $rejected ) ) {
            error_log( '[ADA Repair] Rejected ' . count( $rejected ) . ' invalid fixes: ' . implode( '; ', $rejected ) );
        }

        return array_values( $valid );
    }

    /**
     * Sort fixes by scope priority: theme → component → plugin → instance.
     *
     * Within each scope, sort by confidence descending.
     *
     * @param  array $fixes Array of fix objects.
     * @return array Sorted fixes.
     */
    private function sort_by_scope_priority( $fixes ) {
        usort( $fixes, function( $a, $b ) {
            $scope_a = isset( $a['scope'] ) ? strtolower( $a['scope'] ) : 'instance';
            $scope_b = isset( $b['scope'] ) ? strtolower( $b['scope'] ) : 'instance';

            $priority_a = isset( self::SCOPE_PRIORITY[ $scope_a ] ) ? self::SCOPE_PRIORITY[ $scope_a ] : 99;
            $priority_b = isset( self::SCOPE_PRIORITY[ $scope_b ] ) ? self::SCOPE_PRIORITY[ $scope_b ] : 99;

            if ( $priority_a !== $priority_b ) {
                return $priority_a - $priority_b;
            }

            // Within same scope, higher confidence first.
            $conf_a = isset( $a['confidence'] ) ? (float) $a['confidence'] : 0;
            $conf_b = isset( $b['confidence'] ) ? (float) $b['confidence'] : 0;
            return $conf_b <=> $conf_a;
        } );

        return $fixes;
    }

    /**
     * Extract unique scope values from a set of fixes.
     *
     * @param  array $fixes Array of fix objects.
     * @return array Unique scope strings.
     */
    private function extract_scopes( $fixes ) {
        $scopes = array();
        foreach ( $fixes as $fix ) {
            if ( ! empty( $fix['scope'] ) ) {
                $scopes[] = strtolower( $fix['scope'] );
            }
        }
        return array_unique( $scopes );
    }

    /**
     * Count fixes per scope.
     *
     * @param  array $fixes Array of fix objects.
     * @return array Associative array of scope => count.
     */
    private function count_scopes( $fixes ) {
        $counts = array();
        foreach ( $fixes as $fix ) {
            $scope = isset( $fix['scope'] ) ? strtolower( $fix['scope'] ) : 'instance';
            if ( ! isset( $counts[ $scope ] ) ) {
                $counts[ $scope ] = 0;
            }
            $counts[ $scope ]++;
        }
        return $counts;
    }

    /* ── Legacy Migration ──────────────────────────────────────── */

    /**
     * Migrate legacy file names to v3.1 names.
     *
     * Renames accessibility-fixes.css → style-overrides.css, etc.
     * Only runs once — skips if new files already exist.
     *
     * @param string $repair_dir Path to the /ada-repair/ directory.
     */
    private function migrate_legacy_files( $repair_dir ) {
        $migrations = array(
            self::LEGACY_CSS => self::FILE_CSS,
            self::LEGACY_JS  => self::FILE_JS,
            self::LEGACY_PHP => self::FILE_PHP,
        );

        foreach ( $migrations as $old_name => $new_name ) {
            $old_path = $repair_dir . '/' . $old_name;
            $new_path = $repair_dir . '/' . $new_name;

            if ( file_exists( $old_path ) && ! file_exists( $new_path ) ) {
                // Copy content to new file, keep old as backup.
                $content = file_get_contents( $old_path ); // phpcs:ignore
                ARA_Child_Theme::write_file( $new_path, $content );
                // Rename old file as backup.
                @rename( $old_path, $old_path . '.legacy.bak' ); // phpcs:ignore
            }
        }
    }

    /* ── Helpers ───────────────────────────────────────────────── */

    /**
     * Collect fixes by type from a pre-filtered set.
     *
     * @param  array  $fixes Filtered fixes.
     * @param  string $type  Fix type: css, js, php.
     * @return array
     */
    private function collect_by_type_from( $fixes, $type ) {
        return array_filter( $fixes, function( $fix ) use ( $type ) {
            return isset( $fix['fix_type'] ) && $fix['fix_type'] === $type;
        } );
    }

    /**
     * Backward-compatible collect — uses plan directly.
     *
     * @param  string $type Fix type.
     * @return array
     */
    private function collect_by_type( $type ) {
        if ( empty( $this->plan['accepted'] ) ) {
            return array();
        }
        return $this->collect_by_type_from( $this->plan['accepted'], $type );
    }

    /**
     * Get the v3.1 scope label for a fix.
     *
     * @param  array  $fix Fix object.
     * @return string Scope label.
     */
    private function get_scope_label( $fix ) {
        $scope = isset( $fix['scope'] ) ? strtolower( $fix['scope'] ) : 'instance';

        // Normalize legacy scope names.
        $map = array(
            'global'   => 'Theme-Level',
            'theme'    => 'Theme-Level',
            'template' => 'Component-Level',
            'component' => 'Component-Level',
            'plugin'   => 'Plugin-Specific',
            'instance' => 'Instance-Level',
        );

        return isset( $map[ $scope ] ) ? $map[ $scope ] : 'Instance-Level';
    }

    /**
     * Get a scope tag for use in code comments.
     *
     * @param  array  $fix Fix object.
     * @return string Scope tag like [THEME] or [COMPONENT].
     */
    private function get_scope_tag( $fix ) {
        $scope = isset( $fix['scope'] ) ? strtolower( $fix['scope'] ) : 'instance';
        $tags  = array(
            'global'    => '[THEME]',
            'theme'     => '[THEME]',
            'template'  => '[COMPONENT]',
            'component' => '[COMPONENT]',
            'plugin'    => '[PLUGIN]',
            'instance'  => '[INSTANCE]',
        );
        return isset( $tags[ $scope ] ) ? $tags[ $scope ] : '[INSTANCE]';
    }

    /**
     * Merge CSS fixes into style-overrides.css.
     *
     * v3.1: Organizes output by scope sections.
     */
    private function merge_css( $fixes ) {
        $lines = array(
            '/**',
            ' * ADA Repair Automation — Style Overrides',
            ' * Auto-generated by ADA-CEO Repair Plugin — do not edit manually.',
            ' * File: ' . self::FILE_CSS,
            ' * Generated: ' . current_time( 'mysql' ),
            ' * Run ID: ' . $this->run_id,
            ' */',
            '',
        );

        // Group by scope for organized output.
        $by_scope = $this->group_by_scope( $fixes );

        foreach ( $by_scope as $scope => $scope_fixes ) {
            $label = $this->get_scope_label( $scope_fixes[0] );
            $lines[] = '/* ────────────────────────────────────────────────── */';
            $lines[] = "/* {$label} Fixes */";
            $lines[] = '/* ────────────────────────────────────────────────── */';
            $lines[] = '';

            foreach ( $scope_fixes as $fix ) {
                $tag   = $this->get_scope_tag( $fix );
                $id    = sanitize_text_field( $fix['finding_id'] ?? '' );
                $desc  = sanitize_text_field( $fix['description'] ?? '' );
                $lines[] = "/* {$tag} Fix: {$id} — {$desc} */";
                $lines[] = $fix['code'];
                $lines[] = '';
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * Merge JS fixes into aria-enhancements.js.
     *
     * v3.1: Organizes output by scope, adds scope tags.
     */
    private function merge_js( $fixes ) {
        $lines = array(
            '/**',
            ' * ADA Repair Automation — ARIA Enhancements',
            ' * Auto-generated by ADA-CEO Repair Plugin — do not edit manually.',
            ' * File: ' . self::FILE_JS,
            ' * Generated: ' . current_time( 'mysql' ),
            ' * Run ID: ' . $this->run_id,
            ' */',
            '',
        );

        $by_scope = $this->group_by_scope( $fixes );

        foreach ( $by_scope as $scope => $scope_fixes ) {
            $label = $this->get_scope_label( $scope_fixes[0] );
            $lines[] = "// ── {$label} Fixes ───────────────────────────────";
            $lines[] = '';

            foreach ( $scope_fixes as $fix ) {
                $tag   = $this->get_scope_tag( $fix );
                $id    = sanitize_text_field( $fix['finding_id'] ?? '' );
                $desc  = sanitize_text_field( $fix['description'] ?? '' );
                $lines[] = "// {$tag} Fix: {$id} — {$desc}";
                $lines[] = '(function() {';
                $lines[] = $fix['code'];
                $lines[] = '})();';
                $lines[] = '';
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * Merge PHP fixes into template-overrides.php.
     *
     * v3.1: Organized by scope, uses new file name.
     */
    private function merge_php( $fixes ) {
        $lines = array(
            '<?php',
            '/**',
            ' * ADA Repair Automation — Template Overrides',
            ' * Auto-generated by ADA-CEO Repair Plugin — do not edit manually.',
            ' * File: ' . self::FILE_PHP,
            ' * Generated: ' . current_time( 'mysql' ),
            ' * Run ID: ' . $this->run_id,
            ' */',
            '',
        );

        $by_scope = $this->group_by_scope( $fixes );

        foreach ( $by_scope as $scope => $scope_fixes ) {
            $label = $this->get_scope_label( $scope_fixes[0] );
            $lines[] = "// ── {$label} Fixes ───────────────────────────────";
            $lines[] = '';

            foreach ( $scope_fixes as $fix ) {
                $tag   = $this->get_scope_tag( $fix );
                $id    = sanitize_text_field( $fix['finding_id'] ?? '' );
                $desc  = sanitize_text_field( $fix['description'] ?? '' );
                $lines[] = "// {$tag} Fix: {$id} — {$desc}";
                $lines[] = $fix['code'];
                $lines[] = '';
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * Group fixes by normalized scope.
     *
     * @param  array $fixes Array of fix objects.
     * @return array Associative array of scope => array of fixes, ordered by priority.
     */
    private function group_by_scope( $fixes ) {
        $groups = array();
        $order  = array( 'theme', 'component', 'plugin', 'instance' );

        foreach ( $fixes as $fix ) {
            $scope = isset( $fix['scope'] ) ? strtolower( $fix['scope'] ) : 'instance';
            // Normalize legacy names.
            if ( 'global' === $scope ) {
                $scope = 'theme';
            } elseif ( 'template' === $scope ) {
                $scope = 'component';
            }
            if ( ! isset( $groups[ $scope ] ) ) {
                $groups[ $scope ] = array();
            }
            $groups[ $scope ][] = $fix;
        }

        // Return in priority order.
        $ordered = array();
        foreach ( $order as $key ) {
            if ( isset( $groups[ $key ] ) ) {
                $ordered[ $key ] = $groups[ $key ];
            }
        }
        // Append any scopes not in the order list.
        foreach ( $groups as $key => $val ) {
            if ( ! isset( $ordered[ $key ] ) ) {
                $ordered[ $key ] = $val;
            }
        }

        return $ordered;
    }
}
