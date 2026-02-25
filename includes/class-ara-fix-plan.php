<?php
/**
 * Fix Plan — builds a plan by combining pattern-based fixes with AI-generated suggestions.
 * v3.1 — Automation Report Integration + Scope Priority Ordering.
 *
 * Priority: Theme → Component → Plugin → Instance.
 * Integrates: pattern_decisions, fix_scope_recommendations, repair_hints.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Fix_Plan {

    /** Scope priority (lower = higher priority). */
    const SCOPE_PRIORITY = array(
        'theme'     => 1,
        'global'    => 1,
        'component' => 2,
        'template'  => 2,
        'plugin'    => 3,
        'instance'  => 4,
    );

    private $run_id;
    private $findings;
    private $threshold;

    /** v3.1 — Automation report data. */
    private $has_automation_data;
    private $pattern_decisions;
    private $scope_recommendations;
    private $repair_hints;
    private $automation_patterns;
    private $recurrence_intelligence;

    public function __construct( $run_id ) {
        $this->run_id    = $run_id;
        $this->findings  = get_post_meta( $run_id, '_ara_findings', true );
        $this->threshold = (float) get_option( 'ara_confidence_threshold', 0.70 );

        // v3.1 — Load automation report data.
        $this->has_automation_data    = (bool) get_post_meta( $run_id, '_ara_has_automation_data', true );
        $this->pattern_decisions      = get_post_meta( $run_id, '_ara_pattern_decisions', true );
        $this->scope_recommendations  = get_post_meta( $run_id, '_ara_fix_scope_recommendations', true );
        $this->repair_hints           = get_post_meta( $run_id, '_ara_repair_hints', true );
        $this->automation_patterns    = get_post_meta( $run_id, '_ara_automation_pattern_groups', true );
        $this->recurrence_intelligence = get_post_meta( $run_id, '_ara_recurrence_intelligence', true );
    }

    /**
     * Generate the full fix plan.
     *
     * v3.1 flow: context analysis → pattern clustering → scope classification →
     * automation report integration → global-first strategy → app AI remediations →
     * instance-level pattern fixes → deduplicated AI fixes → scope priority sort → build plan.
     *
     * @return array|WP_Error Plan array on success.
     */
    public function generate() {
        if ( empty( $this->findings ) || ! is_array( $this->findings ) ) {
            return new WP_Error( 'no_findings', __( 'No findings found for this run.', 'ada-repair' ) );
        }

        // 0. Run context analysis.
        $analyzer      = new ARA_Context_Analyzer();
        $context_map   = $analyzer->analyze( true );
        $ai_summary    = $analyzer->get_ai_summary();
        $overfit_risk  = $analyzer->assess_overfitting_risk();

        // v3.2 — Get environment context for targeted fix code generation.
        $env_context   = $analyzer->get_environment_for_fixes();

        // ─── 1. PATTERN RECOGNITION (New in v3.0) ───────────────
        $engine = new ARA_Pattern_Engine();
        $engine->cluster_findings( $this->findings );
        $engine->classify_scope();
        $strategy = $engine->build_global_strategy();

        $all_fixes       = array();
        $covered_ids     = array();
        $content_manual  = array();

        // ─── 1a. AUTOMATION REPORT PATTERNS (New in v3.1) ───────
        // If automation report data exists and pattern decisions have been
        // made, process approved patterns with scope recommendations and
        // repair hints. This takes highest priority.
        if ( $this->has_automation_data && ! empty( $this->automation_patterns ) ) {
            // v3.2 — Map selector origins from automation patterns.
            $selectors = array();
            foreach ( $this->automation_patterns as $pg ) {
                if ( ! empty( $pg['selector_pattern'] ) )        $selectors[] = $pg['selector_pattern'];
                if ( ! empty( $pg['representative_selector'] ) ) $selectors[] = $pg['representative_selector'];
            }
            $env_context['selector_origins'] = $analyzer->map_selector_origins( $selectors, $this->automation_patterns );

            $automation_fixes = $this->process_automation_patterns( $analyzer, $overfit_risk, $env_context );
            if ( ! empty( $automation_fixes ) ) {
                $all_fixes = array_merge( $all_fixes, $automation_fixes );
                foreach ( $automation_fixes as $fix ) {
                    if ( ! empty( $fix['covers_findings'] ) ) {
                        $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
                    }
                    if ( ! empty( $fix['finding_id'] ) ) {
                        $covered_ids[] = $fix['finding_id'];
                    }
                }
            }
        }

        // ─── 1b. APP AI REMEDIATIONS (New in v3.1) ──────────────
        // If the report was imported from the ADA-CEO app and includes
        // AI-generated remediation patterns, convert them to fix objects.
        $app_remediation_fixes = $this->process_app_remediations();
        if ( ! empty( $app_remediation_fixes ) ) {
            $all_fixes = array_merge( $all_fixes, $app_remediation_fixes );
            foreach ( $app_remediation_fixes as $fix ) {
                if ( ! empty( $fix['finding_id'] ) ) {
                    $covered_ids[] = $fix['finding_id'];
                }
            }
        }

        // ─── 1c. AUDITOR PATTERN CLUSTERS (v3.0.0) ──────────────
        // If the report includes pre-computed pattern clusters from the
        // auditor, use them to generate structural fixes routed by scope.
        $auditor_clusters = get_post_meta( $this->run_id, '_ara_pattern_clusters', true );
        if ( ! empty( $auditor_clusters ) && is_array( $auditor_clusters ) ) {
            $cluster_fixes = $this->process_auditor_clusters( $auditor_clusters, $analyzer, $overfit_risk, $env_context );
            if ( ! empty( $cluster_fixes ) ) {
                $all_fixes = array_merge( $all_fixes, $cluster_fixes );
                foreach ( $cluster_fixes as $fix ) {
                    if ( ! empty( $fix['covers_findings'] ) ) {
                        $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
                    }
                }
            }
        }

        // ─── 2. GLOBAL FIXES (highest priority) ─────────────────
        foreach ( $strategy['global_fixes'] as $fix ) {
            // Apply bottleneck safeguards.
            if ( 'high' === $overfit_risk['level'] ) {
                $fix['confidence'] = max( 0.4, $fix['confidence'] - 0.15 );
                $fix['overfitting_warning'] = true;
            }
            $all_fixes[] = $fix;
            if ( ! empty( $fix['covers_findings'] ) ) {
                $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
            }
        }

        // ─── 3. TEMPLATE FIXES ──────────────────────────────────
        foreach ( $strategy['template_fixes'] as $fix ) {
            if ( 'high' === $overfit_risk['level'] ) {
                $fix['confidence'] = max( 0.4, $fix['confidence'] - 0.15 );
                $fix['overfitting_warning'] = true;
            }
            $all_fixes[] = $fix;
            if ( ! empty( $fix['covers_findings'] ) ) {
                $covered_ids = array_merge( $covered_ids, $fix['covers_findings'] );
            }
        }

        // ─── 4. CONTENT-LEVEL (human required, no auto-fix) ────
        $content_manual = $strategy['content_manual'];
        foreach ( $content_manual as $entry ) {
            $covered_ids[] = $entry['finding_id'];
        }

        $covered_ids = array_unique( $covered_ids );

        // ─── 5. INSTANCE-LEVEL pattern fixes (not covered by global/template) ─
        $pattern_hits = array();
        foreach ( $this->findings as $criterion => $findings_list ) {
            foreach ( $findings_list as $finding ) {
                if ( in_array( $finding['finding_id'], $covered_ids, true ) ) {
                    continue;
                }
                $pattern_fix = $this->try_pattern_fix( $finding, $criterion );
                if ( $pattern_fix ) {
                    $pattern_fix['source'] = 'pattern';
                    $pattern_fix['scope']  = ARA_Pattern_Engine::SCOPE_INSTANCE;

                    // Apply bottleneck safeguards.
                    $conflict = $analyzer->assess_plugin_conflict_risk( $finding );
                    if ( $conflict['score'] > 0 ) {
                        $pattern_fix['plugin_conflict_risk'] = $conflict;
                        if ( 'high' === $conflict['level'] ) {
                            $pattern_fix['risk'] = 'medium';
                            $pattern_fix['confidence'] = max( 0.5, $pattern_fix['confidence'] - 0.1 );
                        }
                    }

                    if ( 'high' === $overfit_risk['level'] ) {
                        $pattern_fix['confidence'] = max( 0.4, $pattern_fix['confidence'] - 0.15 );
                        $pattern_fix['overfitting_warning'] = true;
                    }

                    $all_fixes[]    = $pattern_fix;
                    $pattern_hits[] = $finding['finding_id'];
                }
            }
        }

        // ─── 6. DEDUPLICATE & AI FIXES (with pattern summary) ──
        $remaining = $engine->deduplicate_for_ai( $this->findings, $strategy );

        // Remove findings already handled by instance-level pattern fixes.
        $remaining = array_filter( $remaining, function( $f ) use ( $pattern_hits ) {
            return ! in_array( $f['finding_id'], $pattern_hits, true );
        } );
        $remaining = array_values( $remaining );

        if ( ! empty( $remaining ) && ARA_Security::has_api_key() ) {
            $ai         = new ARA_AI();
            $chunks     = array_chunk( $remaining, 10 );
            $ai_context = array(
                'theme'             => wp_get_theme()->get( 'Name' ),
                'ai_summary'        => $ai_summary,
                'overfitting_risk'  => $overfit_risk,
                'pattern_summary'   => $engine->build_pattern_summary_for_ai(),
                'strategy_summary'  => $engine->get_strategy_summary(),
                'environment'       => $env_context,
            );

            // Include app AI remediations so the AI can build on existing analysis.
            $app_remeds = get_post_meta( $this->run_id, '_ara_ai_remediations', true );
            if ( ! empty( $app_remeds ) && is_array( $app_remeds ) ) {
                $ai_context['app_remediations'] = $app_remeds;
            }

            foreach ( $chunks as $chunk ) {
                $ai_fixes = $ai->generate_fixes( $chunk, $ai_context );

                if ( is_wp_error( $ai_fixes ) ) {
                    error_log( 'ARA AI error: ' . $ai_fixes->get_error_message() );
                    continue;
                }

                if ( is_array( $ai_fixes ) ) {
                    foreach ( $ai_fixes as &$fix ) {
                        $fix['source'] = 'ai';
                        $fix['scope']  = ARA_Pattern_Engine::SCOPE_INSTANCE;

                        // Apply plugin conflict safeguard.
                        $finding_id   = isset( $fix['finding_id'] ) ? $fix['finding_id'] : '';
                        $finding_data = $this->find_by_id( $finding_id );
                        if ( $finding_data ) {
                            $conflict = $analyzer->assess_plugin_conflict_risk( $finding_data );
                            if ( $conflict['score'] > 0 ) {
                                $fix['plugin_conflict_risk'] = $conflict;
                            }
                        }

                        // Fallback mode.
                        $conf = isset( $fix['confidence'] ) ? (float) $fix['confidence'] : 0.5;
                        if ( $conf < 0.4 ) {
                            $fix['fallback_mode'] = true;
                            $fix['risk'] = 'high';
                        }
                    }
                    $all_fixes = array_merge( $all_fixes, $ai_fixes );
                }
            }
        }

        // ─── 7. CONFIDENCE DECISION MODEL (v3.0.0) ──────────────
        // Apply fix approval mode based on confidence level.
        // v3.2 — Boost confidence for critical/major severity patterns.
        foreach ( $all_fixes as &$fix ) {
            $sev = isset( $fix['severity'] ) ? $fix['severity'] : '';
            if ( empty( $sev ) ) {
                $sev = isset( $fix['severity_highest'] ) ? $fix['severity_highest'] : '';
            }
            $conf = isset( $fix['confidence'] ) ? (float) $fix['confidence'] : 0.5;
            if ( 'critical' === $sev && $conf < 0.8 ) {
                $fix['confidence'] = min( 0.85, $conf + 0.1 );
                $fix['severity_boosted'] = true;
            } elseif ( 'major' === $sev && $conf < 0.75 ) {
                $fix['confidence'] = min( 0.8, $conf + 0.05 );
                $fix['severity_boosted'] = true;
            }
            $fix['approval_mode'] = $this->determine_approval_mode( $fix );
        }
        unset( $fix );

        // ─── 7b. SCOPE PRIORITY SORT (v3.1) ─────────────────────
        // Sort all fixes: theme → component → plugin → instance.
        // Within each scope, higher confidence first.
        usort( $all_fixes, function( $a, $b ) {
            $scope_a = isset( $a['scope'] ) ? strtolower( $a['scope'] ) : 'instance';
            $scope_b = isset( $b['scope'] ) ? strtolower( $b['scope'] ) : 'instance';

            $pri_a = isset( self::SCOPE_PRIORITY[ $scope_a ] ) ? self::SCOPE_PRIORITY[ $scope_a ] : 99;
            $pri_b = isset( self::SCOPE_PRIORITY[ $scope_b ] ) ? self::SCOPE_PRIORITY[ $scope_b ] : 99;

            if ( $pri_a !== $pri_b ) {
                return $pri_a - $pri_b;
            }

            $conf_a = isset( $a['confidence'] ) ? (float) $a['confidence'] : 0;
            $conf_b = isset( $b['confidence'] ) ? (float) $b['confidence'] : 0;
            return $conf_b <=> $conf_a;
        } );

        // ─── 8. BUILD PLAN with pattern metadata ────────────────
        $plan = $this->build_plan( $all_fixes, $engine, $content_manual );

        // ─── 9. PATTERN-WEIGHTED SCORE RECALCULATION ────────────
        if ( ! empty( $auditor_clusters ) && is_array( $auditor_clusters ) ) {
            $plan['pattern_weighted_score'] = $this->calculate_pattern_weighted_score( $auditor_clusters );
            $plan['pattern_cluster_count']  = count( $auditor_clusters );
        }

        // 10. Store plan, context, and patterns in post meta.
        update_post_meta( $this->run_id, '_ara_fix_plan', $plan );
        update_post_meta( $this->run_id, '_ara_context_map', $context_map );
        update_post_meta( $this->run_id, '_ara_pattern_data', array(
            'patterns' => $engine->get_patterns(),
            'strategy' => $engine->get_strategy_summary(),
        ) );

        // v3.1 — Store automation-aware plan metadata.
        if ( $this->has_automation_data ) {
            update_post_meta( $this->run_id, '_ara_plan_automation_meta', array(
                'has_automation'       => true,
                'pattern_decisions'    => $this->pattern_decisions,
                'approved_count'       => $this->count_decisions( 'approve' ),
                'skipped_count'        => $this->count_decisions( 'skip' ),
                'scope_overrides'      => $this->count_scope_overrides(),
                'scope_distribution'   => $plan['scope_summary'] ?? array(),
                'generated_at'         => current_time( 'mysql' ),
            ) );
        }

        update_post_meta( $this->run_id, '_ara_status', 'planned' );

        return $plan;
    }

    /**
     * Process pre-computed pattern clusters from the auditor.
     *
     * Implements the global fix routing spec:
     * - occurrence_count >= 10 + same WCAG rule + same selector pattern → ONE global fix
     * - Otherwise route by recommended_scope
     *
     * @param  array $clusters      Array of pattern cluster objects from auditor.
     * @param  object $analyzer     Context analyzer instance.
     * @param  array  $overfit_risk Overfitting risk assessment.
     * @return array  Array of fix objects.
     */
    private function process_auditor_clusters( $clusters, $analyzer, $overfit_risk, $env_context = array() ) {
        $fixes = array();

        foreach ( $clusters as $cluster ) {
            $occurrence  = isset( $cluster['occurrence_count'] ) ? (int) $cluster['occurrence_count'] : 0;
            $scope       = isset( $cluster['recommended_scope'] ) ? $cluster['recommended_scope'] : 'component';
            $wcag        = isset( $cluster['wcag_criterion'] ) ? $cluster['wcag_criterion'] : '';
            $rule_id     = isset( $cluster['rule_id'] ) ? $cluster['rule_id'] : '';
            $pattern_id  = isset( $cluster['pattern_id'] ) ? $cluster['pattern_id'] : '';
            $selector    = isset( $cluster['selector_pattern'] ) ? $cluster['selector_pattern'] : '';
            $confidence  = isset( $cluster['confidence_score'] ) ? (float) $cluster['confidence_score'] : 0.5;
            $severity    = isset( $cluster['clustered_severity'] ) ? $cluster['clustered_severity'] : 'minor';
            $hint        = isset( $cluster['fix_strategy_hint'] ) ? $cluster['fix_strategy_hint'] : '';

            // Global fix routing: 10+ occurrences, same rule, same selector pattern → ONE fix.
            if ( $occurrence >= 10 && 'global' === $scope ) {
                // Map to internal scope.
                $internal_scope = ARA_Pattern_Engine::SCOPE_GLOBAL;
            } elseif ( 'template' === $scope ) {
                $internal_scope = ARA_Pattern_Engine::SCOPE_TEMPLATE;
            } else {
                $internal_scope = ARA_Pattern_Engine::SCOPE_INSTANCE;
            }

            // Determine fix type based on rule and criterion.
            $fix_type = 'css';
            if ( strpos( $rule_id, 'aria' ) !== false || strpos( $rule_id, 'role' ) !== false ||
                 strpos( $rule_id, 'tabindex' ) !== false || strpos( $rule_id, 'keyboard' ) !== false ||
                 strpos( $rule_id, 'focus' ) !== false ) {
                $fix_type = 'js';
            }

            // Build the fix code from strategy hint + selector pattern.
            $code = $this->generate_cluster_fix_code( $cluster, $fix_type, $env_context );

            if ( empty( $code ) ) {
                continue;
            }

            // Risk assessment.
            $risk = 'low';
            if ( 'high' === $overfit_risk['level'] ) {
                $confidence = max( 0.4, $confidence - 0.15 );
                $risk = 'medium';
            }
            if ( $occurrence >= 50 ) {
                $risk = 'medium'; // High-impact change.
            }

            // Find all finding IDs covered by this cluster.
            $covered = $this->find_findings_by_criterion_and_rule( $wcag, $rule_id );

            $fixes[] = array(
                'finding_id'         => $pattern_id, // Use pattern_id as the fix identifier.
                'fix_type'           => $fix_type,
                'code'               => $code,
                'description'        => $hint,
                'confidence'         => $confidence,
                'risk'               => $risk,
                'source'             => 'auditor_pattern',
                'scope'              => $internal_scope,
                'criterion'          => $wcag,
                'covers_findings'    => wp_list_pluck( $covered, 'finding_id' ),
                'estimated_coverage' => $occurrence,
                'pattern_id'         => $pattern_id,
                'selector_pattern'   => $selector,
            );
        }

        return $fixes;
    }

    /**
     * Generate fix code from a pattern cluster.
     *
     * v3.2 — Environment-aware: uses theme anatomy, page builder structure,
     * and selector origin data to generate targeted, context-specific fix code.
     *
     * @param  array  $cluster     Pattern cluster.
     * @param  string $fix_type    'css' or 'js'.
     * @param  array  $env_context Environment context from analyzer.
     * @return string Generated code.
     */
    private function generate_cluster_fix_code( $cluster, $fix_type, $env_context = array() ) {
        $selector = isset( $cluster['selector_pattern'] ) ? $cluster['selector_pattern'] : '';
        $repr_sel = isset( $cluster['representative_selector'] ) ? $cluster['representative_selector'] : $selector;
        $rule     = isset( $cluster['rule_id'] ) ? $cluster['rule_id'] : '';
        $wcag     = isset( $cluster['wcag_criterion'] ) ? $cluster['wcag_criterion'] : '';
        $count    = isset( $cluster['occurrence_count'] ) ? $cluster['occurrence_count'] : 0;
        $pid      = isset( $cluster['pattern_id'] ) ? $cluster['pattern_id'] : '';
        $hint     = isset( $cluster['fix_strategy_hint'] ) ? $cluster['fix_strategy_hint'] : '';

        if ( empty( $repr_sel ) ) {
            return '';
        }

        // ── v3.2: Resolve selector origin for targeted fixes ──
        $origin      = $this->resolve_selector_origin( $repr_sel, $env_context );
        $source_info = $origin['source'] ?? 'unknown';
        $builder     = $env_context['builder_name'] ?? '';
        $theme_name  = $env_context['parent_theme_name'] ?? '';

        $header = sprintf(
            "/* Accessibility Patch: %s */\n/* WCAG %s | Rule: %s | Covers %d occurrences */\n/* Source: %s | Generated: %s */\n",
            $pid, $wcag, $rule, $count,
            $this->format_origin_comment( $origin, $theme_name, $builder ),
            current_time( 'Y-m-d' )
        );

        if ( 'css' === $fix_type ) {
            return $this->generate_css_fix( $repr_sel, $rule, $hint, $header, $origin, $env_context );
        }

        // JS fix.
        return $this->generate_js_fix( $repr_sel, $rule, $hint, $header, $origin, $env_context );
    }

    /**
     * Generate a CSS fix with environment-aware specificity handling.
     */
    private function generate_css_fix( $selector, $rule, $hint, $header, $origin, $env_context ) {
        $safe_sel    = esc_html( $selector );
        $source      = $origin['source'] ?? 'unknown';
        $builder     = $env_context['builder_name'] ?? '';
        $builder_str = $env_context['builder_structure'] ?? array();

        // v3.2: For page builder elements, scope CSS within the builder wrapper
        // to ensure sufficient specificity without !important.
        $specificity_prefix = '';
        if ( 'page_builder' === $source && ! empty( $builder_str ) ) {
            if ( 'wpbakery' === $builder && isset( $builder_str['row'] ) ) {
                $specificity_prefix = '.vc_row ';
            } elseif ( 'elementor' === $builder && isset( $builder_str['section'] ) ) {
                $specificity_prefix = '.elementor ';
            } elseif ( 'divi' === $builder ) {
                $specificity_prefix = '#et-boc ';
            }
        }
        // For theme classes, scope under body to gain specificity over defaults.
        if ( 'theme' === $source ) {
            $specificity_prefix = 'body ';
        }

        $scoped_sel = $specificity_prefix . $safe_sel;

        if ( strpos( $rule, 'contrast' ) !== false ) {
            $comment = '  /* Adjust contrast ratio to meet WCAG AA (4.5:1) */';
            if ( ! empty( $hint ) ) {
                $comment = '  /* ' . sanitize_text_field( $hint ) . ' */';
            }
            return $header . $scoped_sel . " {\n" . $comment . "\n  color: #1a1a1a;\n  border-color: #333333;\n}";
        }
        if ( strpos( $rule, 'focus' ) !== false || strpos( $rule, 'outline' ) !== false ) {
            return $header . $scoped_sel . ":focus {\n  outline: 2px solid #005fcc;\n  outline-offset: 2px;\n}\n" .
                   $scoped_sel . ":focus-visible {\n  outline: 2px solid #005fcc;\n  outline-offset: 2px;\n}";
        }
        if ( strpos( $rule, 'reflow' ) !== false ) {
            return $header . "@media (max-width: 320px) {\n  " . $scoped_sel . " {\n    max-width: 100%;\n    overflow-x: hidden;\n  }\n}";
        }
        if ( strpos( $rule, 'text-spacing' ) !== false ) {
            return $header . $scoped_sel . " {\n  line-height: 1.5 !important;\n  letter-spacing: 0.12em !important;\n  word-spacing: 0.16em !important;\n}";
        }
        if ( strpos( $rule, 'target-size' ) !== false ) {
            return $header . $scoped_sel . " {\n  min-width: 44px;\n  min-height: 44px;\n  padding: 8px;\n}";
        }

        // Fallback — include hint as actionable comment.
        $todo = ! empty( $hint ) ? sanitize_text_field( $hint ) : 'Review and apply appropriate fix';
        return $header . $scoped_sel . " {\n  /* " . $todo . " */\n}";
    }

    /**
     * Generate a JS fix with environment-aware DOM targeting.
     */
    private function generate_js_fix( $selector, $rule, $hint, $header, $origin, $env_context ) {
        $js_sel      = str_replace( "'", "\\'", $selector );
        $source      = $origin['source'] ?? 'unknown';
        $builder     = $env_context['builder_name'] ?? '';

        // v3.2: For page builder content, wait for builder frontend rendering
        // which may happen after DOMContentLoaded.
        $event_hook  = 'DOMContentLoaded';
        $delay_wrap  = '';
        $delay_close = '';
        if ( 'page_builder' === $source ) {
            if ( 'wpbakery' === $builder ) {
                // WPBakery uses vc-frontend-ready or loads async.
                $delay_wrap  = "\n  // Wait for WPBakery frontend rendering\n  setTimeout(function() {\n";
                $delay_close = "\n  }, 500);";
            } elseif ( 'elementor' === $builder ) {
                $delay_wrap  = "\n  // Wait for Elementor frontend rendering\n  setTimeout(function() {\n";
                $delay_close = "\n  }, 500);";
            }
        }

        // Build the hint comment.
        $hint_comment = ! empty( $hint ) ? "\n    // Hint: " . sanitize_text_field( $hint ) : '';

        if ( strpos( $rule, 'aria' ) !== false || strpos( $rule, 'role' ) !== false ) {
            $role_attr = 'button'; // Default.
            // Try to infer correct role from hint.
            if ( strpos( $hint, 'navigation' ) !== false || strpos( $hint, 'nav' ) !== false ) {
                $role_attr = 'navigation';
            } elseif ( strpos( $hint, 'banner' ) !== false ) {
                $role_attr = 'banner';
            } elseif ( strpos( $hint, 'complementary' ) !== false || strpos( $hint, 'aside' ) !== false ) {
                $role_attr = 'complementary';
            } elseif ( strpos( $hint, 'region' ) !== false || strpos( $hint, 'landmark' ) !== false ) {
                $role_attr = 'region';
            }

            return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {" . $hint_comment . "\n" .
                "    if (!el.getAttribute('role')) {\n" .
                "      el.setAttribute('role', '" . esc_js( $role_attr ) . "');\n" .
                "      el.setAttribute('tabindex', '0');\n" .
                "    }\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }
        if ( strpos( $rule, 'alt' ) !== false || strpos( $rule, 'image' ) !== false ) {
            return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {" . $hint_comment . "\n" .
                "    if (!el.getAttribute('alt')) {\n" .
                "      el.setAttribute('alt', ''); /* Mark as decorative or add meaningful alt */\n" .
                "    }\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }
        if ( strpos( $rule, 'label' ) !== false || strpos( $rule, 'name' ) !== false ) {
            return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {" . $hint_comment . "\n" .
                "    if (!el.getAttribute('aria-label') && !el.getAttribute('aria-labelledby')) {\n" .
                "      var text = el.textContent.trim();\n" .
                "      if (text) el.setAttribute('aria-label', text);\n" .
                "    }\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }
        if ( strpos( $rule, 'link' ) !== false && strpos( $rule, 'purpose' ) !== false ) {
            return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {" . $hint_comment . "\n" .
                "    var text = (el.textContent || '').trim();\n" .
                "    if (!text || text.length < 2) {\n" .
                "      var title = el.getAttribute('title') || el.getAttribute('href') || '';\n" .
                "      el.setAttribute('aria-label', title);\n" .
                "    }\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }
        if ( strpos( $rule, 'heading' ) !== false ) {
            return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
                "  /* Heading level skip detected — ensure logical heading hierarchy */" . $hint_comment . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {\n" .
                "    el.setAttribute('role', 'heading');\n" .
                "    if (!el.getAttribute('aria-level')) {\n" .
                "      el.setAttribute('aria-level', '2'); /* Review: set correct level */\n" .
                "    }\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }

        // Generic fallback with hint as actionable comment.
        $action = ! empty( $hint ) ? sanitize_text_field( $hint ) : 'Apply accessibility fix for ' . esc_js( $rule );
        return $header . "document.addEventListener('" . $event_hook . "', function() {" . $delay_wrap . "\n" .
            "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {\n" .
            "    /* " . $action . " */\n" .
            "  });" . $delay_close . "\n" .
            "});";
    }

    /**
     * Resolve the origin of the primary class in a selector using env_context.
     *
     * @param  string $selector    CSS selector.
     * @param  array  $env_context Environment context.
     * @return array  Origin info with 'source', 'fix_target', etc.
     */
    private function resolve_selector_origin( $selector, $env_context ) {
        $origins = $env_context['selector_origins'] ?? array();

        // Extract classes from selector.
        preg_match_all( '/\.([a-zA-Z][a-zA-Z0-9_-]+)/', $selector, $matches );
        if ( empty( $matches[1] ) ) {
            return array( 'source' => 'unknown', 'fix_target' => 'css_override' );
        }

        // Check each class against mapped origins (most specific first).
        foreach ( $matches[1] as $class ) {
            if ( isset( $origins[ $class ] ) ) {
                return $origins[ $class ];
            }
        }

        // Fallback: check builder prefixes directly.
        $builder_prefixes = $env_context['builder_prefixes'] ?? array();
        foreach ( $matches[1] as $class ) {
            foreach ( $builder_prefixes as $pfx ) {
                if ( strpos( strtolower( $class ), strtolower( $pfx ) ) === 0 ) {
                    return array(
                        'source'     => 'page_builder',
                        'builder'    => $env_context['builder_name'] ?? '',
                        'prefix'     => $pfx,
                        'fix_target' => 'css_override',
                    );
                }
            }
        }

        // Fallback: check theme prefixes.
        $theme_prefixes = $env_context['class_prefixes'] ?? array();
        foreach ( $matches[1] as $class ) {
            foreach ( $theme_prefixes as $pfx => $info ) {
                if ( strpos( strtolower( $class ), $pfx ) === 0 ) {
                    return array(
                        'source'     => 'theme',
                        'prefix'     => $pfx,
                        'fix_target' => 'child_theme_override',
                    );
                }
            }
        }

        return array( 'source' => 'unknown', 'fix_target' => 'css_override' );
    }

    /**
     * Format an origin into a comment string for the code header.
     */
    private function format_origin_comment( $origin, $theme_name, $builder ) {
        $source = $origin['source'] ?? 'unknown';
        if ( 'page_builder' === $source ) {
            return ucfirst( $builder ) . ' element (CSS override)';
        }
        if ( 'companion_plugin' === $source ) {
            return 'Companion plugin: ' . ( $origin['plugin'] ?? '' );
        }
        if ( 'theme' === $source ) {
            return $theme_name . ' theme (child theme override)';
        }
        if ( 'wordpress_core' === $source ) {
            return 'WordPress core (CSS override)';
        }
        return 'Unknown source (CSS override)';
    }

    /**
     * Find all findings matching a criterion and rule.
     *
     * @param  string $criterion WCAG criterion ID.
     * @param  string $rule      Rule ID.
     * @return array  Matching findings.
     */
    private function find_findings_by_criterion_and_rule( $criterion, $rule ) {
        $matches = array();
        $groups  = array();

        if ( ! empty( $criterion ) && isset( $this->findings[ $criterion ] ) ) {
            $groups = array( $criterion => $this->findings[ $criterion ] );
        } else {
            $groups = $this->findings;
        }

        foreach ( $groups as $findings_list ) {
            foreach ( $findings_list as $f ) {
                $f_rule = isset( $f['rule_triggered'] ) ? $f['rule_triggered'] : '';
                if ( ! empty( $rule ) && $f_rule === $rule ) {
                    $matches[] = $f;
                } elseif ( empty( $rule ) ) {
                    $matches[] = $f;
                }
            }
        }

        return $matches;
    }

    /**
     * Confidence-based approval decision model.
     *
     * High confidence + structural repetition → auto-apply (if enabled).
     * Medium confidence → require preview.
     * Low confidence → manual confirmation required.
     *
     * @param  array  $fix Fix object.
     * @return string 'auto' | 'preview' | 'manual'
     */
    private function determine_approval_mode( $fix ) {
        $confidence = isset( $fix['confidence'] ) ? (float) $fix['confidence'] : 0.5;
        $scope      = isset( $fix['scope'] ) ? $fix['scope'] : '';
        $coverage   = isset( $fix['estimated_coverage'] ) ? (int) $fix['estimated_coverage'] : 1;
        $risk       = isset( $fix['risk'] ) ? $fix['risk'] : 'medium';

        // High confidence + structural scope + low risk → eligible for auto-apply.
        if ( $confidence >= 0.85 && $coverage >= 5 &&
             in_array( $scope, array( ARA_Pattern_Engine::SCOPE_GLOBAL, ARA_Pattern_Engine::SCOPE_TEMPLATE ), true ) &&
             'low' === $risk ) {
            return 'auto';
        }

        // Medium confidence (0.5–0.85) OR medium risk → preview required.
        if ( $confidence >= 0.5 || 'medium' === $risk ) {
            return 'preview';
        }

        // Low confidence (<0.5) OR high risk → manual confirmation.
        return 'manual';
    }

    /**
     * Pattern-weighted score recalculation.
     *
     * 400 repeated minor issues ≠ 400 structural defects.
     * They become 1 structural issue with weighted impact.
     *
     * @param  array $clusters Auditor pattern clusters.
     * @return array Score data with weighted_score and breakdown.
     */
    private function calculate_pattern_weighted_score( $clusters ) {
        $severity_weights = array(
            'critical' => 10,
            'high'     => 5,
            'major'    => 5,
            'medium'   => 2,
            'minor'    => 2,
            'low'      => 0,
            'info'     => 0,
        );

        // Count total raw findings.
        $total_raw = 0;
        foreach ( $this->findings as $findings_list ) {
            $total_raw += count( $findings_list );
        }

        // Calculate clustered (structural) score.
        $structural_deduction = 0;
        $findings_in_clusters = 0;

        foreach ( $clusters as $cluster ) {
            $sev    = isset( $cluster['clustered_severity'] ) ? $cluster['clustered_severity'] : 'minor';
            $weight = isset( $severity_weights[ $sev ] ) ? $severity_weights[ $sev ] : 2;
            $count  = isset( $cluster['occurrence_count'] ) ? (int) $cluster['occurrence_count'] : 0;

            // 1 structural deduction per cluster, NOT per instance.
            $structural_deduction += $weight;
            $findings_in_clusters += $count;
        }

        // Instance findings (not in any cluster).
        $instance_findings = max( 0, $total_raw - $findings_in_clusters );
        $instance_deduction = min( $instance_findings * 2, 30 ); // Cap instance deductions.

        $total_deduction = min( $structural_deduction + $instance_deduction, 100 );
        $weighted_score  = max( 0, 100 - $total_deduction );

        return array(
            'weighted_score'       => $weighted_score,
            'raw_findings_count'   => $total_raw,
            'structural_patterns'  => count( $clusters ),
            'findings_in_clusters' => $findings_in_clusters,
            'instance_findings'    => $instance_findings,
            'structural_deduction' => $structural_deduction,
            'instance_deduction'   => $instance_deduction,
            'explanation'          => sprintf(
                '%d raw findings collapsed into %d structural patterns (%d clustered, %d instance). Weighted score: %d/100.',
                $total_raw, count( $clusters ), $findings_in_clusters, $instance_findings, $weighted_score
            ),
        );
    }

    /**
     * Process AI remediations from the ADA-CEO app report.
     *
     * Converts app aiRemediations into plugin fix objects that can
     * be applied directly, reducing or eliminating the need for
     * additional API calls.
     *
     * @return array Array of fix objects.
     */
    private function process_app_remediations() {
        $remediations = get_post_meta( $this->run_id, '_ara_ai_remediations', true );
        if ( empty( $remediations ) || ! is_array( $remediations ) ) {
            return array();
        }

        $fixes = array();

        foreach ( $remediations as $remediation ) {
            $criterion_id = isset( $remediation['criterion_id'] ) ? $remediation['criterion_id'] : '';
            $rem_findings = isset( $remediation['findings'] ) ? $remediation['findings'] : array();

            if ( empty( $rem_findings ) ) {
                continue;
            }

            foreach ( $rem_findings as $rem ) {
                $rule        = isset( $rem['rule_triggered'] ) ? $rem['rule_triggered'] : '';
                $explanation  = isset( $rem['explanation'] ) ? $rem['explanation'] : '';
                $pattern     = isset( $rem['remediation_pattern'] ) ? $rem['remediation_pattern'] : '';
                $example     = isset( $rem['example_fixes'] ) ? $rem['example_fixes'] : array();

                // Match this remediation to actual findings by rule_triggered + criterion.
                $matched_findings = $this->find_by_rule_and_criterion( $rule, $criterion_id );

                if ( empty( $matched_findings ) ) {
                    continue;
                }

                // Determine fix type and code from example_fixes.
                $fix_type = 'js';
                $code     = '';

                if ( ! empty( $example['css'] ) ) {
                    $fix_type = 'css';
                    $code     = $example['css'];
                } elseif ( ! empty( $example['js'] ) ) {
                    $fix_type = 'js';
                    $code     = $example['js'];
                } elseif ( ! empty( $example['html'] ) ) {
                    // HTML fixes need JS to apply them.
                    $fix_type = 'js';
                    $code     = $this->html_to_js_fix( $example['html'], $matched_findings );
                }

                if ( empty( $code ) ) {
                    continue;
                }

                // Create one fix per matched finding.
                foreach ( $matched_findings as $mf ) {
                    $fixes[] = array(
                        'finding_id'  => $mf['finding_id'],
                        'fix_type'    => $fix_type,
                        'code'        => $code,
                        'description' => ! empty( $pattern ) ? $pattern : $explanation,
                        'confidence'  => 0.8,
                        'risk'        => 'low',
                        'source'      => 'app_ai_remediation',
                        'scope'       => ARA_Pattern_Engine::SCOPE_INSTANCE,
                        'criterion'   => $criterion_id,
                    );
                }
            }
        }

        return $fixes;
    }

    /**
     * Find findings that match a rule_triggered string and criterion ID.
     *
     * @param  string $rule       The rule_triggered value.
     * @param  string $criterion  The WCAG criterion ID.
     * @return array  Matching findings.
     */
    private function find_by_rule_and_criterion( $rule, $criterion ) {
        $matches = array();

        if ( empty( $this->findings ) ) {
            return $matches;
        }

        // Search in the specific criterion group first.
        $search_groups = array();
        if ( ! empty( $criterion ) && isset( $this->findings[ $criterion ] ) ) {
            $search_groups[ $criterion ] = $this->findings[ $criterion ];
        } else {
            $search_groups = $this->findings;
        }

        foreach ( $search_groups as $findings_list ) {
            foreach ( $findings_list as $f ) {
                if ( ! empty( $rule ) && isset( $f['rule_triggered'] ) && $f['rule_triggered'] === $rule ) {
                    $matches[] = $f;
                }
            }
        }

        return $matches;
    }

    /**
     * Convert an HTML example fix into a JS snippet that applies it.
     *
     * @param  string $html     Example HTML fix.
     * @param  array  $findings Matched findings (for selector extraction).
     * @return string JS code.
     */
    private function html_to_js_fix( $html, $findings ) {
        if ( empty( $findings ) ) {
            return '';
        }

        $selector = '';
        foreach ( $findings as $f ) {
            if ( ! empty( $f['selector'] ) ) {
                $selector = $f['selector'];
                break;
            }
        }

        if ( empty( $selector ) ) {
            return '';
        }

        // Generate JS that replaces the element's outerHTML.
        return sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (el) {\n" .
            "    // Apply HTML remediation pattern.\n" .
            "    el.outerHTML = %s;\n" .
            "  }\n" .
            "});",
            esc_js( $selector ),
            wp_json_encode( $html )
        );
    }

    /**
     * Find a finding by its ID across all criteria groups.
     */
    private function find_by_id( $finding_id ) {
        if ( empty( $this->findings ) || empty( $finding_id ) ) {
            return null;
        }
        foreach ( $this->findings as $findings_list ) {
            foreach ( $findings_list as $f ) {
                if ( isset( $f['finding_id'] ) && $f['finding_id'] === $finding_id ) {
                    return $f;
                }
            }
        }
        return null;
    }

    /**
     * Build structured plan with grouping, pattern metadata, and strategy summary.
     *
     * @param array              $fixes           All fix objects.
     * @param ARA_Pattern_Engine $engine           Pattern engine instance.
     * @param array              $content_manual   Content-level findings requiring human review.
     */
    private function build_plan( $fixes, $engine = null, $content_manual = array() ) {
        $accepted = array();
        $deferred = array();

        foreach ( $fixes as $fix ) {
            $confidence = isset( $fix['confidence'] ) ? (float) $fix['confidence'] : 0.5;

            // If confidence < threshold but not a global fix, defer.
            // Global fixes get a lower effective threshold since they have broader impact.
            $effective_threshold = $this->threshold;
            if ( isset( $fix['scope'] ) && ARA_Pattern_Engine::SCOPE_GLOBAL === $fix['scope'] ) {
                $effective_threshold = max( 0.5, $this->threshold - 0.15 );
            }

            if ( $confidence >= $effective_threshold ) {
                $accepted[] = $fix;
            } else {
                $fix['defer_reason'] = 'Below confidence threshold';
                $deferred[]          = $fix;
            }
        }

        // Group accepted by fix_type.
        $by_type = array( 'css' => array(), 'js' => array(), 'php' => array() );
        foreach ( $accepted as $fix ) {
            $type = isset( $fix['fix_type'] ) ? $fix['fix_type'] : 'css';
            if ( ! isset( $by_type[ $type ] ) ) {
                $type = 'css';
            }
            $by_type[ $type ][] = $fix;
        }

        // Group by risk.
        $by_risk = array( 'low' => 0, 'medium' => 0, 'high' => 0 );
        foreach ( $accepted as $fix ) {
            $risk = isset( $fix['risk'] ) ? $fix['risk'] : 'medium';
            if ( isset( $by_risk[ $risk ] ) ) {
                $by_risk[ $risk ]++;
            }
        }

        // Group by scope — v3.1 uses normalized scope names.
        $by_scope = array(
            'theme'     => 0,
            'component' => 0,
            'plugin'    => 0,
            'instance'  => 0,
        );
        // Also track legacy names for backward compatibility.
        $legacy_scope_map = array(
            ARA_Pattern_Engine::SCOPE_GLOBAL   => 'theme',
            ARA_Pattern_Engine::SCOPE_TEMPLATE => 'component',
            ARA_Pattern_Engine::SCOPE_INSTANCE => 'instance',
            'theme'     => 'theme',
            'component' => 'component',
            'plugin'    => 'plugin',
            'instance'  => 'instance',
        );
        foreach ( $accepted as $fix ) {
            $raw_scope = isset( $fix['scope'] ) ? $fix['scope'] : 'instance';
            $norm_scope = isset( $legacy_scope_map[ $raw_scope ] ) ? $legacy_scope_map[ $raw_scope ] : 'instance';
            if ( isset( $by_scope[ $norm_scope ] ) ) {
                $by_scope[ $norm_scope ]++;
            }
        }

        // Group by scope for organized display (v3.1).
        $by_scope_fixes = array(
            'theme'     => array(),
            'component' => array(),
            'plugin'    => array(),
            'instance'  => array(),
        );
        foreach ( $accepted as $fix ) {
            $raw_scope = isset( $fix['scope'] ) ? $fix['scope'] : 'instance';
            $norm_scope = isset( $legacy_scope_map[ $raw_scope ] ) ? $legacy_scope_map[ $raw_scope ] : 'instance';
            $by_scope_fixes[ $norm_scope ][] = $fix;
        }

        $plan = array(
            'generated_at'    => current_time( 'mysql' ),
            'threshold_used'  => $this->threshold,
            'total_fixes'     => count( $fixes ),
            'accepted_count'  => count( $accepted ),
            'deferred_count'  => count( $deferred ),
            'risk_summary'    => $by_risk,
            'scope_summary'   => $by_scope,
            'content_manual'  => $content_manual,
            'by_type'         => $by_type,
            'by_scope'        => $by_scope_fixes,
            'has_automation'  => $this->has_automation_data,
            'accepted'        => $accepted,
            'deferred'        => $deferred,
            'file_map'        => array(
                'css' => 'style-overrides.css',
                'js'  => 'aria-enhancements.js',
                'php' => 'template-overrides.php',
            ),
        );

        // Add pattern strategy summary if available.
        if ( $engine ) {
            $plan['strategy_summary'] = $engine->get_strategy_summary();
        }

        return $plan;
    }

    /* ══════════════════════════════════════════════════════════════
       AUTOMATION REPORT PATTERN PROCESSING (v3.1)
       ══════════════════════════════════════════════════════════════ */

    /**
     * Process automation report pattern groups.
     *
     * Uses pattern decisions (approve/skip), fix scope recommendations,
     * repair hints, and recurrence intelligence to generate targeted fixes.
     * Only approved patterns are processed.
     *
     * @param  object $analyzer     Context analyzer instance.
     * @param  array  $overfit_risk Overfitting risk assessment.
     * @return array  Array of fix objects.
     */
    private function process_automation_patterns( $analyzer, $overfit_risk, $env_context = array() ) {
        $fixes = array();

        if ( empty( $this->automation_patterns ) || ! is_array( $this->automation_patterns ) ) {
            return $fixes;
        }

        foreach ( $this->automation_patterns as $index => $group ) {
            $pattern_id = isset( $group['pattern_id'] ) ? $group['pattern_id'] : 'auto_pattern_' . $index;

            // Check pattern decision — only include approved patterns.
            if ( ! empty( $this->pattern_decisions ) && is_array( $this->pattern_decisions ) ) {
                $decision = isset( $this->pattern_decisions[ $pattern_id ] )
                    ? $this->pattern_decisions[ $pattern_id ]
                    : null;

                if ( $decision && 'skip' === $decision['action'] ) {
                    continue; // User skipped this pattern.
                }
            }

            // Extract group data — keys match automation_report.json schema.
            $wcag        = isset( $group['wcag_criterion'] ) ? $group['wcag_criterion'] : '';
            $rule_id     = isset( $group['rule_triggered'] ) ? $group['rule_triggered'] : ( isset( $group['rule_id'] ) ? $group['rule_id'] : '' );
            $selector    = isset( $group['selector_pattern'] ) ? $group['selector_pattern'] : ( isset( $group['representative_selector'] ) ? $group['representative_selector'] : '' );
            $count       = isset( $group['total_occurrences'] ) ? (int) $group['total_occurrences'] : ( isset( $group['occurrence_count'] ) ? (int) $group['occurrence_count'] : 0 );
            $confidence  = isset( $group['confidence_score'] ) ? (float) $group['confidence_score'] : ( isset( $group['confidence'] ) ? (float) $group['confidence'] : 0.7 );
            $severity    = isset( $group['severity_highest'] ) ? $group['severity_highest'] : ( isset( $group['severity'] ) ? $group['severity'] : 'minor' );
            $region      = isset( $group['component_region'] ) ? $group['component_region'] : '';
            $is_global   = isset( $group['global_candidate'] ) ? (bool) $group['global_candidate'] : false;

            // Determine scope — check for user override first.
            $scope = $this->resolve_scope( $pattern_id, $group );

            // Get repair hint for this pattern.
            $hint = $this->get_repair_hint( $pattern_id );

            // Get scope recommendation for confidence/reasoning.
            $scope_rec = $this->get_scope_recommendation( $pattern_id );

            // Determine fix type.
            $fix_type = $this->determine_fix_type_from_hint( $hint, $rule_id );

            // Generate code from repair hint or fallback to cluster code generation.
            $code = '';
            $fix_hint_text = '';
            if ( ! empty( $hint ) && ! empty( $hint['repair_strategy'] ) ) {
                $fix_hint_text = isset( $group['fix_strategy_hint'] ) ? $group['fix_strategy_hint'] : '';
                $hint['fix_hint'] = $fix_hint_text; // Inject for generate_code_from_hint.
                $code = $this->generate_code_from_hint( $hint, $fix_type, $selector, $env_context );
            }
            if ( empty( $code ) ) {
                // Fallback to existing cluster code gen.
                $cluster_compat = array(
                    'pattern_id'              => $pattern_id,
                    'rule_id'                 => $rule_id,
                    'wcag_criterion'          => $wcag,
                    'selector_pattern'        => $selector,
                    'occurrence_count'        => $count,
                    'representative_selector' => $selector,
                    'fix_strategy_hint'       => isset( $group['fix_strategy_hint'] ) ? $group['fix_strategy_hint'] : '',
                );
                $code = $this->generate_cluster_fix_code( $cluster_compat, $fix_type, $env_context );
            }

            if ( empty( $code ) ) {
                continue;
            }

            // Risk assessment.
            $risk = 'low';
            if ( $is_global && $count >= 50 ) {
                $risk = 'medium';
            }
            if ( 'high' === $overfit_risk['level'] ) {
                $confidence = max( 0.4, $confidence - 0.15 );
                $risk = 'medium';
            }

            // Adjust confidence from scope recommendation.
            if ( $scope_rec ) {
                $rec_conf = isset( $scope_rec['confidence_score'] ) ? (float) $scope_rec['confidence_score']
                    : ( isset( $scope_rec['confidence'] ) ? (float) $scope_rec['confidence'] : 0 );
                if ( $rec_conf > 0 ) {
                    $confidence = max( $confidence, $rec_conf );
                }
            }

            // Find covered findings.
            $covered = $this->find_findings_by_criterion_and_rule( $wcag, $rule_id );

            // Build description.
            $desc = '';
            if ( $scope_rec && ! empty( $scope_rec['reasoning'] ) ) {
                $desc = $scope_rec['reasoning'];
            } else {
                $desc = sprintf( '%s fix for %s (%d occurrences)', ucfirst( $scope ), $wcag, $count );
            }

            $fixes[] = array(
                'finding_id'         => $pattern_id,
                'fix_type'           => $fix_type,
                'code'               => $code,
                'description'        => $desc,
                'confidence'         => $confidence,
                'risk'               => $risk,
                'source'             => 'automation_report',
                'scope'              => $scope,
                'criterion'          => $wcag,
                'covers_findings'    => wp_list_pluck( $covered, 'finding_id' ),
                'estimated_coverage' => $count,
                'pattern_id'         => $pattern_id,
                'selector_pattern'   => $selector,
                'component_region'   => $region,
                'global_candidate'   => $is_global,
                'severity_highest'   => $severity,
                'repair_strategy'    => $hint ? ( $hint['repair_strategy'] ?? '' ) : '',
                'target_files'       => $hint ? ( $hint['suggested_file_targets'] ?? array() ) : array(),
            );
        }

        return $fixes;
    }

    /**
     * Resolve the effective scope for a pattern.
     *
     * Priority: user override → scope recommendation → group data → default.
     *
     * @param  string $pattern_id Pattern identifier.
     * @param  array  $group      Pattern group data.
     * @return string Scope value.
     */
    private function resolve_scope( $pattern_id, $group ) {
        // 1. Check for user scope override in pattern decisions.
        if ( ! empty( $this->pattern_decisions[ $pattern_id ]['override_scope'] ) ) {
            return $this->pattern_decisions[ $pattern_id ]['override_scope'];
        }

        // 2. Check scope recommendation from automation report.
        $scope_rec = $this->get_scope_recommendation( $pattern_id );
        if ( $scope_rec && ! empty( $scope_rec['recommended_scope'] ) ) {
            return $scope_rec['recommended_scope'];
        }

        // 3. Derive from group data.
        if ( ! empty( $group['global_candidate'] ) && $group['global_candidate'] ) {
            return 'theme';
        }
        $occ = isset( $group['total_occurrences'] ) ? (int) $group['total_occurrences']
            : ( isset( $group['occurrence_count'] ) ? (int) $group['occurrence_count'] : 0 );
        if ( $occ >= 3 ) {
            return 'component';
        }

        return 'instance';
    }

    /**
     * Get the repair hint for a pattern.
     *
     * @param  string $pattern_id Pattern identifier.
     * @return array|null Repair hint data or null.
     */
    private function get_repair_hint( $pattern_id ) {
        if ( empty( $this->repair_hints ) || ! is_array( $this->repair_hints ) ) {
            return null;
        }

        foreach ( $this->repair_hints as $hint ) {
            if ( isset( $hint['pattern_id'] ) && $hint['pattern_id'] === $pattern_id ) {
                return $hint;
            }
        }

        return null;
    }

    /**
     * Get the scope recommendation for a pattern.
     *
     * @param  string $pattern_id Pattern identifier.
     * @return array|null Scope recommendation data or null.
     */
    private function get_scope_recommendation( $pattern_id ) {
        if ( empty( $this->scope_recommendations ) || ! is_array( $this->scope_recommendations ) ) {
            return null;
        }

        foreach ( $this->scope_recommendations as $rec ) {
            if ( isset( $rec['pattern_id'] ) && $rec['pattern_id'] === $pattern_id ) {
                return $rec;
            }
        }

        return null;
    }

    /**
     * Determine fix type from repair hint and rule.
     *
     * @param  array|null $hint    Repair hint.
     * @param  string     $rule_id Rule identifier.
     * @return string 'css', 'js', or 'php'.
     */
    private function determine_fix_type_from_hint( $hint, $rule_id ) {
        // Check repair strategy for type hints.
        if ( $hint && ! empty( $hint['repair_strategy'] ) ) {
            $strategy = strtolower( $hint['repair_strategy'] );
            if ( in_array( $strategy, array( 'add-css-override', 'css-override', 'css' ), true ) ) {
                return 'css';
            }
            if ( in_array( $strategy, array( 'inject-aria', 'add-aria-attributes', 'add-keyboard-handler', 'js' ), true ) ) {
                return 'js';
            }
            if ( in_array( $strategy, array( 'template-override', 'php-filter', 'php' ), true ) ) {
                return 'php';
            }
        }

        // Check target files for type clues.
        if ( $hint && ! empty( $hint['suggested_file_targets'] ) ) {
            $targets = implode( ' ', (array) $hint['suggested_file_targets'] );
            if ( strpos( $targets, '.css' ) !== false || strpos( $targets, 'style' ) !== false ) {
                return 'css';
            }
            if ( strpos( $targets, '.php' ) !== false || strpos( $targets, 'template' ) !== false ) {
                return 'php';
            }
        }

        // Fallback to rule-based detection.
        if ( strpos( $rule_id, 'aria' ) !== false || strpos( $rule_id, 'role' ) !== false ||
             strpos( $rule_id, 'tabindex' ) !== false || strpos( $rule_id, 'keyboard' ) !== false ||
             strpos( $rule_id, 'focus' ) !== false || strpos( $rule_id, 'alt' ) !== false ||
             strpos( $rule_id, 'label' ) !== false ) {
            return 'js';
        }

        if ( strpos( $rule_id, 'contrast' ) !== false || strpos( $rule_id, 'reflow' ) !== false ||
             strpos( $rule_id, 'text-spacing' ) !== false ) {
            return 'css';
        }

        return 'js'; // Default.
    }

    /**
     * Generate fix code from a repair hint.
     *
     * v3.2 — Environment-aware: uses selector origins and builder structure
     * to generate correctly scoped and targeted repair code.
     *
     * @param  array  $hint        Repair hint data.
     * @param  string $fix_type    'css', 'js', or 'php'.
     * @param  string $selector    CSS selector.
     * @param  array  $env_context Environment context from analyzer.
     * @return string Generated code.
     */
    private function generate_code_from_hint( $hint, $fix_type, $selector, $env_context = array() ) {
        $strategy = isset( $hint['repair_strategy'] ) ? $hint['repair_strategy'] : '';
        $fix_hint = isset( $hint['fix_hint'] ) ? $hint['fix_hint'] : '';

        if ( empty( $fix_hint ) && empty( $selector ) ) {
            return '';
        }

        // v3.2: Resolve origin for this selector.
        $origin      = $this->resolve_selector_origin( $selector, $env_context );
        $source_info = $origin['source'] ?? 'unknown';
        $builder     = $env_context['builder_name'] ?? '';
        $theme_name  = $env_context['parent_theme_name'] ?? '';

        $header = sprintf(
            "/* Automation Report Fix — Strategy: %s */\n/* Source: %s */\n",
            sanitize_text_field( $strategy ),
            $this->format_origin_comment( $origin, $theme_name, $builder )
        );

        if ( 'css' === $fix_type ) {
            // If fix_hint looks like CSS code, use it directly.
            if ( strpos( $fix_hint, '{' ) !== false ) {
                return $header . $fix_hint;
            }

            // v3.2: Apply specificity scoping based on origin.
            $scoped_sel = $this->apply_specificity_scope( $selector, $origin, $env_context );

            return $header . "/* Hint: " . sanitize_text_field( $fix_hint ) . " */\n" .
                   $scoped_sel . " {\n  /* Apply fix per repair hint */\n}";
        }

        if ( 'js' === $fix_type ) {
            // If fix_hint looks like JS code, wrap it.
            if ( strpos( $fix_hint, 'document.' ) !== false || strpos( $fix_hint, 'function' ) !== false ) {
                return $header . $fix_hint;
            }

            $js_sel = str_replace( "'", "\\'", $selector );

            // v3.2: Add delay for page builder content that renders late.
            $delay_open  = '';
            $delay_close = '';
            if ( 'page_builder' === $source_info ) {
                $delay_open  = "\n  // Wait for " . ucfirst( $builder ) . " frontend rendering\n  setTimeout(function() {\n";
                $delay_close = "\n  }, 500);";
            }

            return $header .
                "// Hint: " . sanitize_text_field( $fix_hint ) . "\n" .
                "document.addEventListener('DOMContentLoaded', function() {" . $delay_open . "\n" .
                "  document.querySelectorAll('" . $js_sel . "').forEach(function(el) {\n" .
                "    /* Apply repair per automation hint */\n" .
                "  });" . $delay_close . "\n" .
                "});";
        }

        if ( 'php' === $fix_type ) {
            // v3.2: Include template file target suggestion from env context.
            $template_target = '';
            $targets = $hint['suggested_file_targets'] ?? array();
            if ( ! empty( $targets ) ) {
                $template_target = "// Suggested file targets: " . implode( ', ', (array) $targets ) . "\n";
            } elseif ( ! empty( $env_context['region_templates'] ) ) {
                // Suggest based on common patterns.
                $template_target = "// Available template regions: " . implode( ', ', array_keys( $env_context['region_templates'] ) ) . "\n";
            }

            return "<?php\n" . $header .
                "// Hint: " . sanitize_text_field( $fix_hint ) . "\n" .
                $template_target .
                "// Apply template override per automation report.\n";
        }

        return '';
    }

    /**
     * Apply specificity scoping to a selector based on its origin.
     *
     * @param  string $selector    Raw selector.
     * @param  array  $origin      Origin info.
     * @param  array  $env_context Environment context.
     * @return string Scoped selector with sufficient specificity.
     */
    private function apply_specificity_scope( $selector, $origin, $env_context ) {
        $safe_sel = esc_html( $selector );
        $source   = $origin['source'] ?? 'unknown';
        $builder  = $env_context['builder_name'] ?? '';
        $builder_str = $env_context['builder_structure'] ?? array();

        if ( 'page_builder' === $source ) {
            if ( 'wpbakery' === $builder )  return '.vc_row ' . $safe_sel;
            if ( 'elementor' === $builder ) return '.elementor ' . $safe_sel;
            if ( 'divi' === $builder )      return '#et-boc ' . $safe_sel;
        }
        if ( 'theme' === $source || 'companion_plugin' === $source ) {
            return 'body ' . $safe_sel;
        }

        return $safe_sel;
    }

    /**
     * Count pattern decisions of a given action.
     *
     * @param  string $action 'approve' or 'skip'.
     * @return int Count.
     */
    private function count_decisions( $action ) {
        if ( empty( $this->pattern_decisions ) || ! is_array( $this->pattern_decisions ) ) {
            return 0;
        }
        $count = 0;
        foreach ( $this->pattern_decisions as $decision ) {
            if ( isset( $decision['action'] ) && $decision['action'] === $action ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Count how many patterns have scope overrides.
     *
     * @return int Count of overrides.
     */
    private function count_scope_overrides() {
        if ( empty( $this->pattern_decisions ) || ! is_array( $this->pattern_decisions ) ) {
            return 0;
        }
        $count = 0;
        foreach ( $this->pattern_decisions as $decision ) {
            if ( ! empty( $decision['override_scope'] ) ) {
                $count++;
            }
        }
        return $count;
    }

    /* ══════════════════════════════════════════════════════════════
       PATTERN-BASED FIXES (no AI needed)
       ══════════════════════════════════════════════════════════════ */

    private function try_pattern_fix( $finding, $criterion ) {
        $method = 'pattern_' . str_replace( '.', '_', $criterion );
        if ( method_exists( $this, $method ) ) {
            return $this->$method( $finding );
        }
        return null;
    }

    /**
     * 1.1.1 — Non-text Content: Add missing alt attributes.
     */
    private function pattern_1_1_1( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $desc     = isset( $f['description'] ) ? sanitize_text_field( $f['description'] ) : '';

        // Generate JS to add alt text.
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (el && !el.getAttribute('alt')) {\n" .
            "    el.setAttribute('alt', '%s');\n" .
            "  }\n" .
            "});",
            esc_js( $selector ),
            esc_js( 'Decorative image' ) // conservative default
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Add missing alt attribute — defaulting to decorative. Review recommended.',
            'confidence'  => 0.7,
            'risk'        => 'low',
        );
    }

    /**
     * 1.3.1 — Info and Relationships: Add ARIA roles.
     */
    private function pattern_1_3_1( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (el && !el.getAttribute('role')) {\n" .
            "    el.setAttribute('role', 'region');\n" .
            "    if (!el.getAttribute('aria-label')) {\n" .
            "      el.setAttribute('aria-label', 'Content section');\n" .
            "    }\n" .
            "  }\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Add ARIA role and label for structural element.',
            'confidence'  => 0.65,
            'risk'        => 'low',
        );
    }

    /**
     * 1.4.10 — Reflow: CSS viewport fix.
     */
    private function pattern_1_4_10( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "@media (max-width: 320px) {\n  %s {\n    max-width: 100%%;\n    overflow-x: auto;\n    word-wrap: break-word;\n  }\n}",
            $selector
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'css',
            'code'        => $code,
            'description' => 'Ensure element reflows at 320px viewport width.',
            'confidence'  => 0.9,
            'risk'        => 'low',
        );
    }

    /**
     * 2.1.1 — Keyboard: Ensure focusability.
     */
    private function pattern_2_1_1( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (el && el.tabIndex < 0) {\n" .
            "    el.tabIndex = 0;\n" .
            "    el.addEventListener('keydown', function(e) {\n" .
            "      if (e.key === 'Enter' || e.key === ' ') {\n" .
            "        e.preventDefault();\n" .
            "        el.click();\n" .
            "      }\n" .
            "    });\n" .
            "  }\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Make element keyboard-accessible with tabindex and key handlers.',
            'confidence'  => 0.85,
            'risk'        => 'low',
        );
    }

    /**
     * 4.1.2 — Name Role Value: Add ARIA attributes.
     */
    private function pattern_4_1_2( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (el) {\n" .
            "    if (!el.getAttribute('role')) el.setAttribute('role', 'button');\n" .
            "    if (!el.getAttribute('aria-label') && !el.textContent.trim()) {\n" .
            "      el.setAttribute('aria-label', 'Interactive element');\n" .
            "    }\n" .
            "  }\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Add ARIA name/role/value for interactive element.',
            'confidence'  => 0.75,
            'risk'        => 'low',
        );
    }

    /**
     * 2.2.2 — Pause Stop Hide: Disable autoplay, inject pause controls, prefers-reduced-motion.
     */
    private function pattern_2_2_2( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $desc     = isset( $f['description'] ) ? strtolower( $f['description'] ) : '';

        // Detect if this is a video/animation/carousel finding.
        $is_video   = ( stripos( $desc, 'video' ) !== false || stripos( $desc, 'autoplay' ) !== false );
        $is_carousel = ( stripos( $desc, 'carousel' ) !== false || stripos( $desc, 'slider' ) !== false || stripos( $desc, 'rotating' ) !== false );

        $fixes = array();

        // CSS: prefers-reduced-motion.
        $css_code = "@media (prefers-reduced-motion: reduce) {\n" .
                    "  {$selector},\n" .
                    "  {$selector} * {\n" .
                    "    animation-duration: 0.01ms !important;\n" .
                    "    animation-iteration-count: 1 !important;\n" .
                    "    transition-duration: 0.01ms !important;\n" .
                    "    scroll-behavior: auto !important;\n" .
                    "  }\n" .
                    "}";

        // JS: pause control injection.
        $js_code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (!el) return;\n" .
            "  // Inject pause/play button.\n" .
            "  var btn = document.createElement('button');\n" .
            "  btn.setAttribute('aria-label', 'Pause animation');\n" .
            "  btn.className = 'ada-pause-btn';\n" .
            "  btn.textContent = '⏸ Pause';\n" .
            "  btn.style.cssText = 'position:absolute;top:8px;right:8px;z-index:999;padding:4px 10px;border:2px solid currentColor;background:rgba(255,255,255,0.9);border-radius:4px;cursor:pointer;font-size:13px;';\n" .
            "  var paused = false;\n" .
            "  btn.addEventListener('click', function() {\n" .
            "    paused = !paused;\n" .
            "    el.style.animationPlayState = paused ? 'paused' : 'running';\n" .
            "    var videos = el.querySelectorAll('video');\n" .
            "    videos.forEach(function(v) { paused ? v.pause() : v.play(); });\n" .
            "    btn.textContent = paused ? '▶ Play' : '⏸ Pause';\n" .
            "    btn.setAttribute('aria-label', paused ? 'Play animation' : 'Pause animation');\n" .
            "  });\n" .
            "  el.style.position = el.style.position || 'relative';\n" .
            "  el.insertBefore(btn, el.firstChild);\n" .
            "  // Auto-stop videos with autoplay.\n" .
            "  el.querySelectorAll('video[autoplay]').forEach(function(v) {\n" .
            "    v.removeAttribute('autoplay');\n" .
            "    v.pause();\n" .
            "  });\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $js_code,
            'css_code'    => $css_code,
            'description' => 'Inject pause/play control and respect prefers-reduced-motion for auto-playing content.',
            'confidence'  => 0.8,
            'risk'        => 'low',
        );
    }

    /**
     * 1.4.11 — Non-text Contrast: Ensure focus indicators and borders meet 3:1 ratio.
     */
    private function pattern_1_4_11( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "%s {\n" .
            "  border-color: #333 !important;\n" .
            "}\n\n" .
            "%s:focus,\n%s:focus-visible {\n" .
            "  outline: 3px solid #005fcc !important;\n" .
            "  outline-offset: 2px !important;\n" .
            "}\n\n" .
            "/* Ensure interactive elements have visible borders */\n" .
            "%s:hover {\n" .
            "  border-color: #111 !important;\n" .
            "}",
            $selector, $selector, $selector, $selector
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'css',
            'code'        => $code,
            'description' => 'Improve non-text contrast for borders and focus indicators (3:1 ratio).',
            'confidence'  => 0.85,
            'risk'        => 'low',
        );
    }

    /**
     * 2.4.3 — Focus Order: Fix tabindex for logical focus flow.
     */
    private function pattern_2_4_3( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var el = document.querySelector('%s');\n" .
            "  if (!el) return;\n" .
            "  // Remove positive tabindex that disrupts focus order.\n" .
            "  if (el.tabIndex > 0) {\n" .
            "    el.tabIndex = 0;\n" .
            "  }\n" .
            "  // Ensure all interactive children are in natural DOM order.\n" .
            "  var interactives = el.querySelectorAll('[tabindex]');\n" .
            "  interactives.forEach(function(child) {\n" .
            "    if (parseInt(child.getAttribute('tabindex'), 10) > 0) {\n" .
            "      child.setAttribute('tabindex', '0');\n" .
            "    }\n" .
            "  });\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Normalize focus order by removing positive tabindex values.',
            'confidence'  => 0.8,
            'risk'        => 'low',
        );
    }

    /**
     * 3.3.1 — Error Identification: Associate form errors with fields.
     */
    private function pattern_3_3_1( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var field = document.querySelector('%s');\n" .
            "  if (!field) return;\n" .
            "  // Create or find error container.\n" .
            "  var errorId = field.id ? field.id + '-error' : 'field-error-' + Math.random().toString(36).substr(2,9);\n" .
            "  var errorEl = document.getElementById(errorId);\n" .
            "  if (!errorEl) {\n" .
            "    errorEl = document.createElement('span');\n" .
            "    errorEl.id = errorId;\n" .
            "    errorEl.className = 'ada-field-error';\n" .
            "    errorEl.setAttribute('role', 'alert');\n" .
            "    errorEl.setAttribute('aria-live', 'assertive');\n" .
            "    errorEl.style.cssText = 'color:#c62828;font-size:13px;display:none;margin-top:4px;';\n" .
            "    field.parentNode.insertBefore(errorEl, field.nextSibling);\n" .
            "  }\n" .
            "  // Wire up aria-describedby and aria-invalid.\n" .
            "  var existing = field.getAttribute('aria-describedby') || '';\n" .
            "  if (existing.indexOf(errorId) === -1) {\n" .
            "    field.setAttribute('aria-describedby', (existing + ' ' + errorId).trim());\n" .
            "  }\n" .
            "  // Listen for invalid event.\n" .
            "  field.addEventListener('invalid', function(e) {\n" .
            "    field.setAttribute('aria-invalid', 'true');\n" .
            "    errorEl.textContent = field.validationMessage || 'This field has an error.';\n" .
            "    errorEl.style.display = 'block';\n" .
            "  });\n" .
            "  field.addEventListener('input', function() {\n" .
            "    if (field.validity.valid) {\n" .
            "      field.setAttribute('aria-invalid', 'false');\n" .
            "      errorEl.style.display = 'none';\n" .
            "    }\n" .
            "  });\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Associate error messages with form fields using aria-describedby and aria-invalid.',
            'confidence'  => 0.85,
            'risk'        => 'low',
        );
    }

    /**
     * 3.3.3 — Error Suggestion: Add help text and correction hints to form fields.
     */
    private function pattern_3_3_3( $f ) {
        if ( empty( $f['selector'] ) ) {
            return null;
        }

        $selector = sanitize_text_field( $f['selector'] );
        $code = sprintf(
            "document.addEventListener('DOMContentLoaded', function() {\n" .
            "  var field = document.querySelector('%s');\n" .
            "  if (!field) return;\n" .
            "  // Add help text / suggestion container.\n" .
            "  var helpId = field.id ? field.id + '-help' : 'field-help-' + Math.random().toString(36).substr(2,9);\n" .
            "  var helpEl = document.getElementById(helpId);\n" .
            "  if (!helpEl) {\n" .
            "    helpEl = document.createElement('span');\n" .
            "    helpEl.id = helpId;\n" .
            "    helpEl.className = 'ada-field-help';\n" .
            "    helpEl.setAttribute('aria-live', 'polite');\n" .
            "    helpEl.style.cssText = 'color:#555;font-size:12px;display:none;margin-top:4px;font-style:italic;';\n" .
            "    field.parentNode.insertBefore(helpEl, field.nextSibling);\n" .
            "  }\n" .
            "  // Wire up aria-describedby.\n" .
            "  var existing = field.getAttribute('aria-describedby') || '';\n" .
            "  if (existing.indexOf(helpId) === -1) {\n" .
            "    field.setAttribute('aria-describedby', (existing + ' ' + helpId).trim());\n" .
            "  }\n" .
            "  // Provide suggestions on invalid.\n" .
            "  field.addEventListener('invalid', function(e) {\n" .
            "    var type = field.type;\n" .
            "    var suggestion = '';\n" .
            "    if (type === 'email') suggestion = 'Please enter an email address like user@example.com';\n" .
            "    else if (type === 'url') suggestion = 'Please enter a URL like https://example.com';\n" .
            "    else if (type === 'tel') suggestion = 'Please enter a phone number like (555) 123-4567';\n" .
            "    else if (field.pattern) suggestion = field.title || 'Please match the required format.';\n" .
            "    else if (field.required && !field.value) suggestion = 'This field is required.';\n" .
            "    else suggestion = field.validationMessage;\n" .
            "    if (suggestion) {\n" .
            "      helpEl.textContent = suggestion;\n" .
            "      helpEl.style.display = 'block';\n" .
            "    }\n" .
            "  });\n" .
            "  field.addEventListener('input', function() {\n" .
            "    if (field.validity.valid) helpEl.style.display = 'none';\n" .
            "  });\n" .
            "});",
            esc_js( $selector )
        );

        return array(
            'finding_id'  => $f['finding_id'],
            'fix_type'    => 'js',
            'code'        => $code,
            'description' => 'Add error suggestion / help text for form field with aria-describedby.',
            'confidence'  => 0.8,
            'risk'        => 'low',
        );
    }
}
