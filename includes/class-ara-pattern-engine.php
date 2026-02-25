<?php
/**
 * Pattern Engine — clusters findings, classifies fix scope, builds global-first strategy.
 *
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Pattern_Engine {

    /**
     * Scope classification constants.
     */
    const SCOPE_GLOBAL   = 'GLOBAL';
    const SCOPE_TEMPLATE = 'TEMPLATE';
    const SCOPE_INSTANCE = 'INSTANCE';
    const SCOPE_CONTENT  = 'CONTENT';

    /**
     * Flat list of all findings.
     *
     * @var array
     */
    private $findings = array();

    /**
     * Generated pattern clusters.
     *
     * @var array
     */
    private $patterns = array();

    /**
     * Strategy summary after build_global_strategy().
     *
     * @var array
     */
    private $strategy_summary = array();

    /* ══════════════════════════════════════════════════════════════
       STEP 1: CLUSTER FINDINGS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Cluster findings into pattern groups.
     *
     * Groups by: criterion ID, element type, shared CSS classes,
     * shared DOM parent, shared selector fragments, ARIA issues,
     * CSS property violations.
     *
     * @param  array $findings_by_criterion Associative: criterion_id => array of findings.
     * @return array Array of pattern cluster objects.
     */
    public function cluster_findings( $findings_by_criterion ) {
        // Flatten findings and tag with criterion.
        $this->findings = array();
        foreach ( $findings_by_criterion as $criterion => $list ) {
            foreach ( $list as $f ) {
                $f['_criterion'] = $criterion;
                $this->findings[] = $f;
            }
        }

        if ( empty( $this->findings ) ) {
            return array();
        }

        // Build raw clusters using multiple dimensions.
        $raw_clusters = array();

        // --- Cluster by criterion + element type ---
        foreach ( $this->findings as $f ) {
            $el_type  = $this->detect_element_type( $f );
            $key      = $f['_criterion'] . '::' . $el_type;
            if ( ! isset( $raw_clusters[ $key ] ) ) {
                $raw_clusters[ $key ] = array(
                    'criterion'    => $f['_criterion'],
                    'element_type' => $el_type,
                    'findings'     => array(),
                    'selectors'    => array(),
                    'classes'      => array(),
                    'pages'        => array(),
                    'aria_issues'  => array(),
                    'css_issues'   => array(),
                );
            }
            $raw_clusters[ $key ]['findings'][] = $f;

            if ( ! empty( $f['selector'] ) ) {
                $raw_clusters[ $key ]['selectors'][] = $f['selector'];
            }
            if ( ! empty( $f['page_url'] ) ) {
                $raw_clusters[ $key ]['pages'][ $f['page_url'] ] = true;
            }

            // Extract CSS classes from selector.
            $classes = $this->extract_css_classes( isset( $f['selector'] ) ? $f['selector'] : '' );
            foreach ( $classes as $cls ) {
                if ( ! isset( $raw_clusters[ $key ]['classes'][ $cls ] ) ) {
                    $raw_clusters[ $key ]['classes'][ $cls ] = 0;
                }
                $raw_clusters[ $key ]['classes'][ $cls ]++;
            }

            // Detect ARIA issue type.
            $aria = $this->detect_aria_issue( $f );
            if ( $aria ) {
                $raw_clusters[ $key ]['aria_issues'][ $aria ] = true;
            }

            // Detect CSS property issue.
            $css_issue = $this->detect_css_issue( $f );
            if ( $css_issue ) {
                $raw_clusters[ $key ]['css_issues'][ $css_issue ] = true;
            }
        }

        // Filter: only keep clusters with 2+ findings (patterns).
        // Single-finding groups are instance-level by default.
        $this->patterns = array();
        $pattern_idx    = 0;

        foreach ( $raw_clusters as $key => $cluster ) {
            $count = count( $cluster['findings'] );

            // Find shared selectors (common fragments).
            $shared_selectors = $this->find_shared_selector_fragments( $cluster['selectors'] );

            // Find shared classes (appearing in >50% of findings).
            $shared_classes = array();
            foreach ( $cluster['classes'] as $cls => $freq ) {
                if ( $freq >= max( 2, $count * 0.5 ) ) {
                    $shared_classes[] = $cls;
                }
            }

            // Compute confidence based on similarity metrics.
            $confidence = $this->compute_pattern_confidence( $cluster, $shared_selectors, $shared_classes );

            $this->patterns[] = array(
                'pattern_id'           => 'PAT-' . str_pad( ++$pattern_idx, 3, '0', STR_PAD_LEFT ),
                'criterion'            => $cluster['criterion'],
                'element_type'         => $cluster['element_type'],
                'number_of_occurrences' => $count,
                'pages_affected'       => count( $cluster['pages'] ),
                'shared_selectors'     => $shared_selectors,
                'shared_classes'       => $shared_classes,
                'shared_attributes'    => array_keys( $cluster['aria_issues'] ),
                'css_issues'           => array_keys( $cluster['css_issues'] ),
                'confidence_score'     => $confidence,
                'finding_ids'          => wp_list_pluck( $cluster['findings'], 'finding_id' ),
                'findings'             => $cluster['findings'],
                'scope'                => '', // filled in classify_scope()
            );
        }

        // Sort by occurrence count descending (highest-frequency first).
        usort( $this->patterns, function( $a, $b ) {
            return $b['number_of_occurrences'] - $a['number_of_occurrences'];
        } );

        return $this->patterns;
    }

    /* ══════════════════════════════════════════════════════════════
       STEP 2: CLASSIFY FIX SCOPE
       ══════════════════════════════════════════════════════════════ */

    /**
     * Classify each pattern's scope.
     *
     * @return array Patterns with scope filled in.
     */
    public function classify_scope() {
        foreach ( $this->patterns as &$pattern ) {
            $pattern['scope'] = $this->determine_scope( $pattern );
        }
        return $this->patterns;
    }

    /**
     * Determine scope for a single pattern.
     *
     * @param  array  $pattern Pattern cluster.
     * @return string One of GLOBAL, TEMPLATE, INSTANCE, CONTENT.
     */
    private function determine_scope( $pattern ) {
        // CONTENT-level: alt text, link text, editorial content.
        if ( $this->is_content_level( $pattern ) ) {
            return self::SCOPE_CONTENT;
        }

        $occurrences = $pattern['number_of_occurrences'];
        $pages       = $pattern['pages_affected'];
        $confidence  = $pattern['confidence_score'];

        // GLOBAL: 3+ occurrences across 2+ pages, high confidence, structural elements.
        if ( $occurrences >= 3 && $pages >= 2 && $confidence >= 0.6 ) {
            return self::SCOPE_GLOBAL;
        }

        // GLOBAL: many occurrences even on single page (theme-wide element).
        if ( $occurrences >= 5 && $confidence >= 0.7 ) {
            return self::SCOPE_GLOBAL;
        }

        // TEMPLATE: 2+ occurrences with shared selectors or classes.
        if ( $occurrences >= 2 && ( ! empty( $pattern['shared_selectors'] ) || ! empty( $pattern['shared_classes'] ) ) ) {
            return self::SCOPE_TEMPLATE;
        }

        // INSTANCE: everything else.
        return self::SCOPE_INSTANCE;
    }

    /**
     * Detect if a pattern requires human/content-level intervention.
     */
    private function is_content_level( $pattern ) {
        $criterion = $pattern['criterion'];

        // Alt text with meaningful content is always content-level.
        if ( '1.1.1' === $criterion ) {
            // Check if findings suggest meaningful images (not decorative).
            foreach ( $pattern['findings'] as $f ) {
                $desc = isset( $f['description'] ) ? strtolower( $f['description'] ) : '';
                if ( strpos( $desc, 'meaningful' ) !== false ||
                     strpos( $desc, 'informative' ) !== false ||
                     strpos( $desc, 'functional' ) !== false ) {
                    return true;
                }
            }
            // Decorative images can be auto-fixed, so check occurrence count.
            if ( $pattern['number_of_occurrences'] < 3 ) {
                return false; // small count: treat as instance
            }
        }

        // Ambiguous link text.
        if ( '2.4.4' === $criterion || '2.4.9' === $criterion ) {
            return true;
        }

        // Complex semantic restructuring.
        if ( '1.3.1' === $criterion ) {
            foreach ( $pattern['findings'] as $f ) {
                $desc = isset( $f['description'] ) ? strtolower( $f['description'] ) : '';
                if ( strpos( $desc, 'heading hierarchy' ) !== false ||
                     strpos( $desc, 'semantic structure' ) !== false ||
                     strpos( $desc, 'reading order' ) !== false ) {
                    // Only content-level if it requires editorial judgment.
                    if ( strpos( $desc, 'content' ) !== false || strpos( $desc, 'editorial' ) !== false ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /* ══════════════════════════════════════════════════════════════
       STEP 3: GLOBAL-FIRST STRATEGY
       ══════════════════════════════════════════════════════════════ */

    /**
     * Build a global-first remediation strategy.
     *
     * Solves highest-frequency patterns first,
     * prefers one CSS/JS patch over many individual fixes,
     * calculates coverage and risk.
     *
     * @return array Strategy with global_fixes, template_fixes, instance_fixes, content_manual, summary.
     */
    public function build_global_strategy() {
        $global_fixes    = array();
        $template_fixes  = array();
        $instance_fixes  = array();
        $content_manual  = array();

        $total_findings          = count( $this->findings );
        $global_coverage_count   = 0;
        $template_coverage_count = 0;

        foreach ( $this->patterns as $pattern ) {
            switch ( $pattern['scope'] ) {
                case self::SCOPE_GLOBAL:
                    $fix = $this->generate_global_fix( $pattern );
                    if ( $fix ) {
                        $fix['pattern_id']        = $pattern['pattern_id'];
                        $fix['covers_findings']   = $pattern['finding_ids'];
                        $fix['estimated_coverage'] = $pattern['number_of_occurrences'];
                        $fix['risk_score']        = $this->compute_risk_score( $pattern, 'global' );
                        $fix['possible_regressions'] = $this->identify_regressions( $pattern, 'global' );
                        $global_fixes[]           = $fix;
                        $global_coverage_count   += $pattern['number_of_occurrences'];
                    }
                    break;

                case self::SCOPE_TEMPLATE:
                    $fix = $this->generate_template_fix( $pattern );
                    if ( $fix ) {
                        $fix['pattern_id']         = $pattern['pattern_id'];
                        $fix['covers_findings']    = $pattern['finding_ids'];
                        $fix['estimated_coverage'] = $pattern['number_of_occurrences'];
                        $fix['risk_score']         = $this->compute_risk_score( $pattern, 'template' );
                        $template_fixes[]          = $fix;
                        $template_coverage_count  += $pattern['number_of_occurrences'];
                    }
                    break;

                case self::SCOPE_INSTANCE:
                    // Instance-level fixes are handled individually later by fix-plan.
                    foreach ( $pattern['findings'] as $f ) {
                        $instance_fixes[] = array(
                            'finding_id' => $f['finding_id'],
                            'pattern_id' => $pattern['pattern_id'],
                            'scope'      => self::SCOPE_INSTANCE,
                        );
                    }
                    break;

                case self::SCOPE_CONTENT:
                    foreach ( $pattern['findings'] as $f ) {
                        $content_manual[] = array(
                            'finding_id' => $f['finding_id'],
                            'pattern_id' => $pattern['pattern_id'],
                            'reason'     => 'Human Required — Not Suitable for Auto Repair',
                            'criterion'  => $pattern['criterion'],
                        );
                    }
                    break;
            }
        }

        $this->strategy_summary = array(
            'total_findings'          => $total_findings,
            'global_fix_count'        => count( $global_fixes ),
            'global_findings_covered' => $global_coverage_count,
            'template_fix_count'      => count( $template_fixes ),
            'template_findings_covered' => $template_coverage_count,
            'instance_fix_count'      => count( $instance_fixes ),
            'content_manual_count'    => count( $content_manual ),
            'coverage_percentage'     => $total_findings > 0 ? round( ( $global_coverage_count + $template_coverage_count ) / $total_findings * 100, 1 ) : 0,
        );

        return array(
            'global_fixes'    => $global_fixes,
            'template_fixes'  => $template_fixes,
            'instance_fixes'  => $instance_fixes,
            'content_manual'  => $content_manual,
            'summary'         => $this->strategy_summary,
            'patterns'        => $this->patterns,
        );
    }

    /* ══════════════════════════════════════════════════════════════
       GLOBAL / TEMPLATE FIX GENERATORS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Generate a single global-scope fix for a pattern cluster.
     *
     * @param  array      $pattern Pattern cluster.
     * @return array|null Fix object or null.
     */
    private function generate_global_fix( $pattern ) {
        $criterion = $pattern['criterion'];

        // Build a combined selector from shared fragments.
        $selector = $this->build_global_selector( $pattern );
        if ( empty( $selector ) ) {
            return null;
        }

        $fix = null;

        switch ( $criterion ) {
            case '1.4.11': // Non-text Contrast — global focus styles.
                $fix = array(
                    'fix_type'    => 'css',
                    'code'        => "{$selector}:focus,\n{$selector}:focus-visible {\n  outline: 3px solid #005fcc !important;\n  outline-offset: 2px !important;\n}\n\n{$selector}:hover {\n  border-color: #111 !important;\n}",
                    'description' => sprintf( 'Global focus and contrast fix for %d %s elements across %d pages.', $pattern['number_of_occurrences'], $pattern['element_type'], $pattern['pages_affected'] ),
                    'confidence'  => min( 0.95, $pattern['confidence_score'] + 0.1 ),
                    'risk'        => 'low',
                );
                break;

            case '1.4.10': // Reflow — global viewport fix.
                $fix = array(
                    'fix_type'    => 'css',
                    'code'        => "@media (max-width: 320px) {\n  {$selector} {\n    max-width: 100%;\n    overflow-x: auto;\n    word-wrap: break-word;\n  }\n}",
                    'description' => sprintf( 'Global reflow fix for %d elements ensuring 320px viewport compliance.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.9,
                    'risk'        => 'low',
                );
                break;

            case '2.1.1': // Keyboard — global focusability.
                $fix = array(
                    'fix_type'    => 'js',
                    'code'        => "document.addEventListener('DOMContentLoaded', function() {\n  document.querySelectorAll('" . esc_js( $selector ) . "').forEach(function(el) {\n    if (el.tabIndex < 0) {\n      el.tabIndex = 0;\n      el.addEventListener('keydown', function(e) {\n        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); el.click(); }\n      });\n    }\n  });\n});",
                    'description' => sprintf( 'Global keyboard accessibility fix for %d %s elements.', $pattern['number_of_occurrences'], $pattern['element_type'] ),
                    'confidence'  => 0.85,
                    'risk'        => 'low',
                );
                break;

            case '2.2.2': // Pause Stop Hide — global animation control.
                $css_part = "@media (prefers-reduced-motion: reduce) {\n  {$selector},\n  {$selector} * {\n    animation-duration: 0.01ms !important;\n    animation-iteration-count: 1 !important;\n    transition-duration: 0.01ms !important;\n    scroll-behavior: auto !important;\n  }\n}";
                $fix = array(
                    'fix_type'    => 'css',
                    'code'        => $css_part,
                    'description' => sprintf( 'Global prefers-reduced-motion fix for %d animated elements.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.9,
                    'risk'        => 'low',
                );
                break;

            case '4.1.2': // Name Role Value — global ARIA.
                $fix = array(
                    'fix_type'    => 'js',
                    'code'        => "document.addEventListener('DOMContentLoaded', function() {\n  document.querySelectorAll('" . esc_js( $selector ) . "').forEach(function(el) {\n    if (!el.getAttribute('role')) el.setAttribute('role', 'button');\n    if (!el.getAttribute('aria-label') && !el.textContent.trim()) {\n      el.setAttribute('aria-label', 'Interactive element');\n    }\n  });\n});",
                    'description' => sprintf( 'Global ARIA name/role/value fix for %d elements.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.75,
                    'risk'        => 'low',
                );
                break;

            case '2.4.3': // Focus Order — global tabindex normalization.
                $fix = array(
                    'fix_type'    => 'js',
                    'code'        => "document.addEventListener('DOMContentLoaded', function() {\n  document.querySelectorAll('" . esc_js( $selector ) . " [tabindex]').forEach(function(el) {\n    if (parseInt(el.getAttribute('tabindex'), 10) > 0) {\n      el.setAttribute('tabindex', '0');\n    }\n  });\n});",
                    'description' => sprintf( 'Global focus order normalization for %d containers.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.8,
                    'risk'        => 'low',
                );
                break;

            case '3.3.1': // Error Identification — global form error wiring.
            case '3.3.3': // Error Suggestion.
                $fix = array(
                    'fix_type'    => 'js',
                    'code'        => "document.addEventListener('DOMContentLoaded', function() {\n  document.querySelectorAll('" . esc_js( $selector ) . "').forEach(function(field) {\n    if (!field.id) field.id = 'f-' + Math.random().toString(36).substr(2,9);\n    var errorId = field.id + '-error';\n    if (document.getElementById(errorId)) return;\n    var errorEl = document.createElement('span');\n    errorEl.id = errorId;\n    errorEl.className = 'ada-field-error';\n    errorEl.setAttribute('role', 'alert');\n    errorEl.setAttribute('aria-live', 'assertive');\n    errorEl.style.cssText = 'color:#c62828;font-size:13px;display:none;margin-top:4px;';\n    field.parentNode.insertBefore(errorEl, field.nextSibling);\n    var existing = field.getAttribute('aria-describedby') || '';\n    if (existing.indexOf(errorId) === -1) field.setAttribute('aria-describedby', (existing + ' ' + errorId).trim());\n    field.addEventListener('invalid', function() {\n      field.setAttribute('aria-invalid', 'true');\n      errorEl.textContent = field.validationMessage || 'This field has an error.';\n      errorEl.style.display = 'block';\n    });\n    field.addEventListener('input', function() {\n      if (field.validity.valid) { field.setAttribute('aria-invalid', 'false'); errorEl.style.display = 'none'; }\n    });\n  });\n});",
                    'description' => sprintf( 'Global form error identification fix for %d form fields.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.85,
                    'risk'        => 'low',
                );
                break;

            case '1.3.1': // Info and Relationships — global ARIA roles.
                $fix = array(
                    'fix_type'    => 'js',
                    'code'        => "document.addEventListener('DOMContentLoaded', function() {\n  document.querySelectorAll('" . esc_js( $selector ) . "').forEach(function(el) {\n    if (!el.getAttribute('role')) {\n      el.setAttribute('role', 'region');\n      if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', 'Content section');\n    }\n  });\n});",
                    'description' => sprintf( 'Global ARIA role/label fix for %d structural elements.', $pattern['number_of_occurrences'] ),
                    'confidence'  => 0.65,
                    'risk'        => 'low',
                );
                break;

            default:
                // Unknown criterion — defer to AI with pattern summary.
                return null;
        }

        if ( $fix ) {
            $fix['scope']              = self::SCOPE_GLOBAL;
            $fix['source']             = 'pattern_global';
            $fix['pattern_confidence'] = $pattern['confidence_score'];
            $fix['auto_fix_confidence'] = $fix['confidence'];
            $fix['risk_level']         = $fix['risk'];
            $fix['fallback_plan']      = 'Revert to instance-level fixes if global patch causes regressions.';
        }

        return $fix;
    }

    /**
     * Generate a template-scope fix for a pattern cluster.
     */
    private function generate_template_fix( $pattern ) {
        // Template fixes use the same logic as global but with tighter selectors.
        $fix = $this->generate_global_fix( $pattern );
        if ( $fix ) {
            $fix['scope']  = self::SCOPE_TEMPLATE;
            $fix['source'] = 'pattern_template';
            $fix['description'] = str_replace( 'Global', 'Template-level', $fix['description'] );
            // Slightly lower confidence for template scope.
            $fix['confidence'] = max( 0.5, $fix['confidence'] - 0.05 );
        }
        return $fix;
    }

    /* ══════════════════════════════════════════════════════════════
       PERFORMANCE: DEDUPLICATE FOR AI
       ══════════════════════════════════════════════════════════════ */

    /**
     * Deduplicate findings for AI consumption.
     *
     * For patterns already covered by global/template fixes, remove duplicates.
     * For remaining patterns, compress to a summary (one representative + count).
     *
     * @param  array $findings_by_criterion All findings grouped by criterion.
     * @param  array $strategy              Output from build_global_strategy().
     * @return array Deduplicated array of findings for AI.
     */
    public function deduplicate_for_ai( $findings_by_criterion, $strategy ) {
        // Collect finding IDs already covered by global or template fixes.
        $covered_ids = array();

        foreach ( $strategy['global_fixes'] as $fix ) {
            if ( ! empty( $fix['covers_findings'] ) ) {
                $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
            }
        }
        foreach ( $strategy['template_fixes'] as $fix ) {
            if ( ! empty( $fix['covers_findings'] ) ) {
                $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
            }
        }
        // Content-level are excluded from AI too (human required).
        foreach ( $strategy['content_manual'] as $entry ) {
            $covered_ids[] = $entry['finding_id'];
        }

        $covered_ids = array_unique( $covered_ids );

        // Build deduplicated list: only instance-level findings that need AI.
        $deduped = array();
        $seen_selectors = array();

        foreach ( $findings_by_criterion as $criterion => $list ) {
            foreach ( $list as $f ) {
                if ( in_array( $f['finding_id'], $covered_ids, true ) ) {
                    continue;
                }

                // Collapse identical selector + criterion combos.
                $dedup_key = $criterion . '::' . ( isset( $f['selector'] ) ? $f['selector'] : '' );
                if ( isset( $seen_selectors[ $dedup_key ] ) ) {
                    // Add count to existing.
                    $seen_selectors[ $dedup_key ]['_duplicate_count']++;
                    continue;
                }

                $f['_duplicate_count'] = 1;
                $f['_criterion']       = $criterion;
                $seen_selectors[ $dedup_key ] = &$f;
                $deduped[] = &$f;
                unset( $f );
            }
        }

        return $deduped;
    }

    /* ══════════════════════════════════════════════════════════════
       STRATEGY SUMMARY
       ══════════════════════════════════════════════════════════════ */

    /**
     * Get the strategy summary.
     *
     * @return array
     */
    public function get_strategy_summary() {
        return $this->strategy_summary;
    }

    /**
     * Get all pattern clusters.
     *
     * @return array
     */
    public function get_patterns() {
        return $this->patterns;
    }

    /**
     * Build a compressed pattern summary string for AI context.
     *
     * @return string Human-readable summary of patterns.
     */
    public function build_pattern_summary_for_ai() {
        if ( empty( $this->patterns ) ) {
            return '';
        }

        $lines = array( 'PATTERN ANALYSIS SUMMARY:' );
        $lines[] = sprintf( 'Total patterns detected: %d', count( $this->patterns ) );
        $lines[] = '';

        foreach ( $this->patterns as $p ) {
            $lines[] = sprintf(
                '- %s [%s] %s: %d occurrences across %d pages (scope: %s, confidence: %s)',
                $p['pattern_id'],
                $p['criterion'],
                $p['element_type'],
                $p['number_of_occurrences'],
                $p['pages_affected'],
                $p['scope'],
                number_format( $p['confidence_score'], 2 )
            );

            if ( ! empty( $p['shared_selectors'] ) ) {
                $lines[] = '  Shared selectors: ' . implode( ', ', array_slice( $p['shared_selectors'], 0, 5 ) );
            }
            if ( ! empty( $p['shared_classes'] ) ) {
                $lines[] = '  Shared classes: ' . implode( ', ', array_slice( $p['shared_classes'], 0, 5 ) );
            }
        }

        return implode( "\n", $lines );
    }

    /* ══════════════════════════════════════════════════════════════
       HELPER METHODS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Detect element type from selector or description.
     */
    private function detect_element_type( $finding ) {
        $selector = isset( $finding['selector'] ) ? strtolower( $finding['selector'] ) : '';
        $desc     = isset( $finding['description'] ) ? strtolower( $finding['description'] ) : '';
        $summary  = isset( $finding['element_summary'] ) ? strtolower( $finding['element_summary'] ) : '';

        $combined = $selector . ' ' . $desc . ' ' . $summary;

        $types = array(
            'button'   => array( 'button', 'btn', 'submit', 'cta' ),
            'link'     => array( '<a', 'href', 'anchor', 'link' ),
            'input'    => array( 'input', 'textarea', 'select', 'field', 'form' ),
            'image'    => array( 'img', 'image', 'picture', 'figure', 'svg' ),
            'nav'      => array( 'nav', 'menu', 'navigation', 'breadcrumb' ),
            'heading'  => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'heading' ),
            'video'    => array( 'video', 'iframe', 'embed', 'player', 'media' ),
            'slider'   => array( 'slider', 'carousel', 'swiper', 'slick', 'owl' ),
            'modal'    => array( 'modal', 'dialog', 'popup', 'overlay', 'lightbox' ),
            'table'    => array( 'table', 'grid', 'datagrid' ),
        );

        foreach ( $types as $type => $keywords ) {
            foreach ( $keywords as $kw ) {
                if ( strpos( $combined, $kw ) !== false ) {
                    return $type;
                }
            }
        }

        return 'element';
    }

    /**
     * Extract CSS class names from a selector string.
     */
    private function extract_css_classes( $selector ) {
        $classes = array();
        if ( preg_match_all( '/\.([a-zA-Z_-][\w-]*)/', $selector, $matches ) ) {
            $classes = array_unique( $matches[1] );
        }
        return $classes;
    }

    /**
     * Detect ARIA-related issue type from finding description.
     */
    private function detect_aria_issue( $finding ) {
        $desc = isset( $finding['description'] ) ? strtolower( $finding['description'] ) : '';

        if ( strpos( $desc, 'aria-label' ) !== false ) return 'missing-aria-label';
        if ( strpos( $desc, 'aria-describedby' ) !== false ) return 'missing-aria-describedby';
        if ( strpos( $desc, 'role' ) !== false ) return 'missing-role';
        if ( strpos( $desc, 'aria-invalid' ) !== false ) return 'missing-aria-invalid';
        if ( strpos( $desc, 'aria-live' ) !== false ) return 'missing-aria-live';
        if ( strpos( $desc, 'alt' ) !== false ) return 'missing-alt';
        if ( strpos( $desc, 'tabindex' ) !== false ) return 'tabindex-issue';

        return null;
    }

    /**
     * Detect CSS property issue from finding description.
     */
    private function detect_css_issue( $finding ) {
        $desc = isset( $finding['description'] ) ? strtolower( $finding['description'] ) : '';

        if ( strpos( $desc, 'contrast' ) !== false ) return 'contrast';
        if ( strpos( $desc, 'focus' ) !== false ) return 'focus-style';
        if ( strpos( $desc, 'outline' ) !== false ) return 'outline';
        if ( strpos( $desc, 'reflow' ) !== false ) return 'reflow';
        if ( strpos( $desc, 'overflow' ) !== false ) return 'overflow';
        if ( strpos( $desc, 'animation' ) !== false || strpos( $desc, 'autoplay' ) !== false ) return 'animation';

        return null;
    }

    /**
     * Find shared selector fragments from an array of selectors.
     */
    private function find_shared_selector_fragments( $selectors ) {
        if ( count( $selectors ) < 2 ) {
            return $selectors;
        }

        // Extract all class-based fragments.
        $all_fragments = array();
        foreach ( $selectors as $sel ) {
            $classes = $this->extract_css_classes( $sel );
            foreach ( $classes as $cls ) {
                if ( ! isset( $all_fragments[ $cls ] ) ) {
                    $all_fragments[ $cls ] = 0;
                }
                $all_fragments[ $cls ]++;
            }
        }

        // Keep fragments appearing in >50% of selectors.
        $threshold = max( 2, count( $selectors ) * 0.5 );
        $shared    = array();
        foreach ( $all_fragments as $frag => $count ) {
            if ( $count >= $threshold ) {
                $shared[] = '.' . $frag;
            }
        }

        // If no shared class fragments, try to find common tag-based patterns.
        if ( empty( $shared ) ) {
            $tag_counts = array();
            foreach ( $selectors as $sel ) {
                if ( preg_match( '/^(\w+)/', $sel, $m ) ) {
                    $tag = strtolower( $m[1] );
                    if ( ! isset( $tag_counts[ $tag ] ) ) {
                        $tag_counts[ $tag ] = 0;
                    }
                    $tag_counts[ $tag ]++;
                }
            }
            foreach ( $tag_counts as $tag => $count ) {
                if ( $count >= $threshold ) {
                    $shared[] = $tag;
                }
            }
        }

        return ! empty( $shared ) ? $shared : array_slice( array_unique( $selectors ), 0, 3 );
    }

    /**
     * Build a combined CSS selector for global fixes from pattern data.
     */
    private function build_global_selector( $pattern ) {
        // Prefer shared classes.
        if ( ! empty( $pattern['shared_classes'] ) ) {
            $parts = array();
            foreach ( $pattern['shared_classes'] as $cls ) {
                $parts[] = '.' . $cls;
            }
            return implode( ', ', $parts );
        }

        // Fall back to shared selectors.
        if ( ! empty( $pattern['shared_selectors'] ) ) {
            return implode( ', ', array_slice( $pattern['shared_selectors'], 0, 5 ) );
        }

        // Last resort: element type.
        $el = $pattern['element_type'];
        $type_map = array(
            'button' => 'button, .btn, [role="button"], input[type="submit"], input[type="button"]',
            'link'   => 'a',
            'input'  => 'input, textarea, select',
            'image'  => 'img',
            'nav'    => 'nav, [role="navigation"]',
            'video'  => 'video, .video-container',
            'slider' => '.slider, .carousel, .swiper',
        );

        return isset( $type_map[ $el ] ) ? $type_map[ $el ] : '';
    }

    /**
     * Compute pattern confidence based on similarity metrics.
     */
    private function compute_pattern_confidence( $cluster, $shared_selectors, $shared_classes ) {
        $count = count( $cluster['findings'] );
        $pages = count( $cluster['pages'] );

        $confidence = 0.4; // base

        // More occurrences = higher confidence.
        if ( $count >= 5 ) {
            $confidence += 0.2;
        } elseif ( $count >= 3 ) {
            $confidence += 0.15;
        } elseif ( $count >= 2 ) {
            $confidence += 0.1;
        }

        // Multi-page presence.
        if ( $pages >= 3 ) {
            $confidence += 0.15;
        } elseif ( $pages >= 2 ) {
            $confidence += 0.1;
        }

        // Shared selectors / classes.
        if ( ! empty( $shared_classes ) ) {
            $confidence += 0.15;
        }
        if ( ! empty( $shared_selectors ) && count( $shared_selectors ) <= 3 ) {
            $confidence += 0.1;
        }

        return min( 0.98, $confidence );
    }

    /**
     * Compute a risk score for a fix strategy.
     */
    private function compute_risk_score( $pattern, $strategy_type ) {
        $risk = 0.2; // base low risk

        // Global fixes have slightly higher risk due to broader scope.
        if ( 'global' === $strategy_type ) {
            $risk += 0.1;
        }

        // More pages affected = slightly higher risk.
        if ( $pattern['pages_affected'] >= 5 ) {
            $risk += 0.1;
        }

        // CSS-only fixes are safer.
        $criterion = $pattern['criterion'];
        $css_criteria = array( '1.4.10', '1.4.11', '2.2.2' );
        if ( in_array( $criterion, $css_criteria, true ) ) {
            $risk -= 0.1;
        }

        return max( 0.1, min( 0.9, $risk ) );
    }

    /**
     * Identify potential regressions for a fix strategy.
     */
    private function identify_regressions( $pattern, $strategy_type ) {
        $regressions = array();

        if ( 'global' === $strategy_type ) {
            if ( ! empty( $pattern['shared_classes'] ) ) {
                $regressions[] = 'Global CSS may affect elements sharing classes but not requiring fixes.';
            }
            if ( $pattern['element_type'] === 'button' || $pattern['element_type'] === 'link' ) {
                $regressions[] = 'Broad selector may apply to interactive elements that already have correct styles.';
            }
        }

        $criterion = $pattern['criterion'];
        if ( in_array( $criterion, array( '1.4.11', '1.4.10' ), true ) ) {
            $regressions[] = 'CSS overrides may conflict with theme-specific responsive breakpoints.';
        }

        if ( empty( $regressions ) ) {
            $regressions[] = 'No significant regression risks identified.';
        }

        return $regressions;
    }
}
