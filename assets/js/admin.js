/**
 * ADA Repair Automation — Admin JavaScript v3.2
 * Vanilla JS + jQuery (bundled with WP).
 * Wizard UI, site analysis, pattern approval, bulk actions.
 */

(function($) {
    'use strict';

    /* ── Globals ────────────────────────────────────────────────── */
    var ajaxUrl = araData.ajaxUrl;
    var nonce   = araData.nonce;

    /* ── Utility ────────────────────────────────────────────────── */
    function showStatus(selector, msg, type) {
        var $box = $(selector);
        $box.removeClass('ara-status--success ara-status--error')
            .addClass(type ? 'ara-status--' + type : '')
            .html(msg)
            .slideDown(200);
    }

    function hideStatus(selector) {
        $(selector).slideUp(200);
    }

    function adminUrl(path) {
        return ajaxUrl.replace('admin-ajax.php', '') + path;
    }

    /* ══════════════════════════════════════════════════════════════
       IMPORT TAB
       ══════════════════════════════════════════════════════════════ */

    var $dropZone, $fileInput, $fileName, $importBtn;

    function initImportTab() {
        $dropZone  = $('#ara-drop-zone');
        $fileInput = $('#ara-file-input');
        $fileName  = $('#ara-file-name');
        $importBtn = $('#ara-import-btn');

        if (!$dropZone.length) return;

        $dropZone.on('click', function(e) {
            if ($(e.target).closest('#ara-browse-btn').length) return;
            $fileInput[0].click();
        });

        $('#ara-browse-btn').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $fileInput[0].click();
        });

        $dropZone.on('dragover dragenter', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $dropZone.addClass('ara-drag-over');
        }).on('dragleave', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $dropZone.removeClass('ara-drag-over');
        });

        $dropZone.on('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $dropZone.removeClass('ara-drag-over');
            var files = e.originalEvent.dataTransfer.files;
            if (files.length) {
                $fileInput[0].files = files;
                onFileSelected();
            }
        });

        $fileInput.on('change', onFileSelected);
    }

    function onFileSelected() {
        var file = $fileInput[0].files[0];
        if (file) {
            $fileName.text(file.name);
            $importBtn.prop('disabled', false);
        }
    }

    $(document).ready(initImportTab);

    // Import form submit.
    $(document).on('submit', '#ara-import-form', function(e) {
        e.preventDefault();
        hideStatus('#ara-import-status');

        var file = $fileInput[0].files[0];
        if (!file) return;

        var formData = new FormData();
        formData.append('action', 'ara_import_report');
        formData.append('nonce', nonce);
        formData.append('report_file', file);

        $importBtn.prop('disabled', true);
        showStatus('#ara-import-status', '<span class="ara-spinner"></span> ' + araData.strings.importing);

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(res) {
                if (res.success) {
                    showStatus('#ara-import-status', '✓ ' + res.data.message, 'success');
                    setTimeout(function() { location.reload(); }, 1500);
                } else {
                    showStatus('#ara-import-status', '✗ ' + res.data.message, 'error');
                    $importBtn.prop('disabled', false);
                }
            },
            error: function() {
                showStatus('#ara-import-status', '✗ ' + araData.strings.error, 'error');
                $importBtn.prop('disabled', false);
            }
        });
    });

    // Delete run.
    $(document).on('click', '.ara-delete-run', function() {
        if (!confirm('Delete this audit run? This cannot be undone.')) return;
        var $btn = $(this);
        var runId = $btn.data('run');

        $.post(ajaxUrl, {
            action: 'ara_delete_run',
            nonce: nonce,
            run_id: runId
        }, function(res) {
            if (res.success) {
                $btn.closest('tr').fadeOut(300, function() { $(this).remove(); });
            } else {
                alert(res.data.message);
            }
        });
    });

    /* ══════════════════════════════════════════════════════════════
       PATTERN REVIEW TAB (v3.1) — Approve / Skip / Override
       ══════════════════════════════════════════════════════════════ */

    // Single pattern approve.
    $(document).on('click', '.ara-pattern-approve', function() {
        var $btn  = $(this);
        patternDecision($btn.data('run'), $btn.data('pattern'), 'approve', $btn);
    });

    // Single pattern skip.
    $(document).on('click', '.ara-pattern-skip', function() {
        var $btn  = $(this);
        patternDecision($btn.data('run'), $btn.data('pattern'), 'skip', $btn);
    });

    // Scope override change.
    $(document).on('change', '.ara-scope-override', function() {
        var $sel = $(this);
        var runId   = $sel.data('run');
        var pattern = $sel.data('pattern');
        var scope   = $sel.val();

        $.post(ajaxUrl, {
            action: 'ara_pattern_decision',
            nonce: nonce,
            run_id: runId,
            pattern_id: pattern,
            decision: 'override_scope',
            override_scope: scope
        });
    });

    function patternDecision(runId, patternId, action, $btn) {
        var $card = $btn.closest('.ara-pattern-card');
        $btn.prop('disabled', true);

        $.post(ajaxUrl, {
            action: 'ara_pattern_decision',
            nonce: nonce,
            run_id: runId,
            pattern_id: patternId,
            decision: action
        }, function(res) {
            if (res.success) {
                $card.removeClass('ara-pattern-card--approved ara-pattern-card--skipped');
                if (action === 'approve') {
                    $card.addClass('ara-pattern-card--approved');
                    $card.find('.ara-pattern-approve').prop('disabled', true);
                    $card.find('.ara-pattern-skip').prop('disabled', false);
                } else {
                    $card.addClass('ara-pattern-card--skipped');
                    $card.find('.ara-pattern-skip').prop('disabled', true);
                    $card.find('.ara-pattern-approve').prop('disabled', false);
                }
                updateDecisionSummary(res.data.summary);
            } else {
                $btn.prop('disabled', false);
                alert(res.data.message || 'Error saving decision.');
            }
        }).fail(function() {
            $btn.prop('disabled', false);
        });
    }

    function updateDecisionSummary(summary) {
        if (summary && $('#ara-decision-summary').length) {
            $('#ara-decision-summary').text(
                summary.approved + ' approved, ' +
                summary.skipped + ' skipped, ' +
                summary.pending + ' pending'
            );
        }
    }

    // Bulk approve all.
    $(document).on('click', '.ara-bulk-approve', function() {
        var runId = $(this).data('run');
        bulkDecision(runId, 'approve');
    });

    // Bulk skip all.
    $(document).on('click', '.ara-bulk-skip', function() {
        var runId = $(this).data('run');
        bulkDecision(runId, 'skip');
    });

    function bulkDecision(runId, action) {
        $.post(ajaxUrl, {
            action: 'ara_bulk_pattern_decision',
            nonce: nonce,
            run_id: runId,
            decision: action
        }, function(res) {
            if (res.success) {
                // Update all cards visually.
                $('.ara-pattern-card').each(function() {
                    var $card = $(this);
                    $card.removeClass('ara-pattern-card--approved ara-pattern-card--skipped');
                    if (action === 'approve') {
                        $card.addClass('ara-pattern-card--approved');
                        $card.find('.ara-pattern-approve').prop('disabled', true);
                        $card.find('.ara-pattern-skip').prop('disabled', false);
                    } else {
                        $card.addClass('ara-pattern-card--skipped');
                        $card.find('.ara-pattern-skip').prop('disabled', true);
                        $card.find('.ara-pattern-approve').prop('disabled', false);
                    }
                });
                updateDecisionSummary(res.data.summary);
            }
        });
    }

    /* ══════════════════════════════════════════════════════════════
       FINDINGS TAB — Generate Plan
       ══════════════════════════════════════════════════════════════ */

    $(document).on('click', '.ara-generate-plan', function() {
        if (!araData.hasKey) {
            alert(araData.strings.noApiKey);
            return;
        }

        var $btn  = $(this);
        var runId = $btn.data('run');
        $btn.prop('disabled', true);

        showStatus('#ara-plan-status', '<span class="ara-spinner"></span> ' + araData.strings.generating);

        $.post(ajaxUrl, {
            action: 'ara_generate_plan',
            nonce: nonce,
            run_id: runId
        }, function(res) {
            if (res.success) {
                var d = res.data;
                showStatus('#ara-plan-status',
                    '✓ Plan generated: ' + d.accepted_count + ' accepted, ' +
                    d.deferred_count + ' deferred.',
                    'success'
                );
                setTimeout(function() {
                    window.location.href = adminUrl('admin.php?page=ara-dashboard&tab=plan&run=' + runId);
                }, 1500);
            } else {
                showStatus('#ara-plan-status', '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            showStatus('#ara-plan-status', '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       PREVIEW & APPLY TAB
       ══════════════════════════════════════════════════════════════ */

    // Confirmation checkbox.
    $(document).on('change', '#ara-confirm-checkbox', function() {
        $('.ara-apply-btn').prop('disabled', !this.checked);
    });

    // Apply button.
    $(document).on('click', '.ara-apply-btn', function() {
        if (!confirm(araData.strings.confirmApply)) return;

        var $btn  = $(this);
        var runId = $btn.data('run');
        $btn.prop('disabled', true);

        showStatus('#ara-apply-status', '<span class="ara-spinner"></span> ' + araData.strings.applying);

        $.post(ajaxUrl, {
            action: 'ara_apply_fixes',
            nonce: nonce,
            run_id: runId
        }, function(res) {
            if (res.success) {
                showStatus('#ara-apply-status', '✓ ' + res.data.message, 'success');
                setTimeout(function() {
                    window.location.href = adminUrl('admin.php?page=ara-history');
                }, 2000);
            } else {
                showStatus('#ara-apply-status', '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            showStatus('#ara-apply-status', '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       HISTORY & ROLLBACK TAB
       ══════════════════════════════════════════════════════════════ */

    $(document).on('click', '.ara-rollback-btn', function() {
        if (!confirm(araData.strings.confirmRollback)) return;

        var $btn  = $(this);
        var runId = $btn.data('run');
        $btn.prop('disabled', true);

        showStatus('#ara-rollback-status', '<span class="ara-spinner"></span> ' + araData.strings.rollingBack);

        $.post(ajaxUrl, {
            action: 'ara_rollback',
            nonce: nonce,
            run_id: runId
        }, function(res) {
            if (res.success) {
                showStatus('#ara-rollback-status', '✓ ' + res.data.message, 'success');
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showStatus('#ara-rollback-status', '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            showStatus('#ara-rollback-status', '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       SETTINGS TAB
       ══════════════════════════════════════════════════════════════ */

    var $slider = $('#ara_confidence_threshold');
    if ($slider.length) {
        $slider.on('input', function() {
            var val = Math.round(parseFloat(this.value) * 100);
            $('#ara-threshold-display').text(val + '%');
        });
    }

    $('#ara_api_key').on('input', function() {
        $('#ara-test-key').prop('disabled', !this.value.trim());
    });

    $('#ara-test-key').on('click', function() {
        var $btn = $(this);
        var keyField = $('#ara_api_key').val();
        $btn.prop('disabled', true);
        $('#ara-test-result').html('<span class="ara-spinner"></span> Testing…');

        $.post(ajaxUrl, {
            action: 'ara_test_api_key',
            nonce: nonce,
            api_key: keyField || ''
        }, function(res) {
            if (res.success) {
                $('#ara-test-result').html('<span style="color:var(--ara-success);">✓ ' + res.data.message + '</span>');
            } else {
                $('#ara-test-result').html('<span style="color:var(--ara-danger);">✗ ' + res.data.message + '</span>');
            }
            $btn.prop('disabled', false);
        }).fail(function() {
            $('#ara-test-result').html('<span style="color:var(--ara-danger);">✗ Connection failed.</span>');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       CONTEXT TAB
       ══════════════════════════════════════════════════════════════ */

    $('#ara-run-context').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true);
        showStatus('#ara-context-status', '<span class="ara-spinner"></span> ' + araData.strings.analyzing);

        $.post(ajaxUrl, {
            action: 'ara_analyze_context',
            nonce: nonce
        }, function(res) {
            if (res.success) {
                showStatus('#ara-context-status', '✓ ' + res.data.message, 'success');
                setTimeout(function() { location.reload(); }, 1200);
            } else {
                showStatus('#ara-context-status', '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            showStatus('#ara-context-status', '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       PATTERN ANALYSIS (v3.0)
       ══════════════════════════════════════════════════════════════ */

    $(document).on('click', '.ara-analyze-patterns', function() {
        var $btn  = $(this);
        var runId = $btn.data('run');
        $btn.prop('disabled', true);

        showStatus('#ara-pattern-status', '<span class="ara-spinner"></span> ' + (araData.strings.analyzingPatterns || 'Analyzing patterns…'));

        $.post(ajaxUrl, {
            action: 'ara_analyze_patterns',
            nonce: nonce,
            run_id: runId
        }, function(res) {
            if (res.success) {
                var d = res.data;
                var summary = '✓ ' + d.message;
                if (d.strategy) {
                    summary += ' — ' + (d.strategy.global_fix_count || 0) + ' global, '
                        + (d.strategy.template_fix_count || 0) + ' template, '
                        + (d.strategy.instance_fix_count || 0) + ' instance, '
                        + (d.strategy.content_manual_count || 0) + ' manual review.';
                }
                showStatus('#ara-pattern-status', summary, 'success');
            } else {
                showStatus('#ara-pattern-status', '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            showStatus('#ara-pattern-status', '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

    // Test write access.
    $(document).on('click', '#ara-test-write, #ara-settings-test-write', function() {
        var $btn = $(this);
        var resultSelector = $btn.attr('id') === 'ara-test-write' ? '#ara-write-result' : '#ara-settings-write-result';
        $btn.prop('disabled', true);
        $(resultSelector).html('<span class="ara-spinner"></span> ' + araData.strings.testingWrite);

        $.post(ajaxUrl, {
            action: 'ara_test_write',
            nonce: nonce
        }, function(res) {
            if (res.success) {
                $(resultSelector).html('<span style="color:var(--ara-success);">✓ ' + res.data.message + '</span>');
            } else {
                $(resultSelector).html('<span style="color:var(--ara-danger);">✗ ' + res.data.message + '</span>');
            }
            $btn.prop('disabled', false);
        }).fail(function() {
            $(resultSelector).html('<span style="color:var(--ara-danger);">✗ Connection failed.</span>');
            $btn.prop('disabled', false);
        });
    });

    /* ══════════════════════════════════════════════════════════════
       ANALYZE SITE TAB  (Step 1 — v3.2)
       ══════════════════════════════════════════════════════════════ */

    function runSiteAnalysis() {
        var $btn     = $('#ara-run-analysis');
        var $spinner = $('#ara-analysis-spinner');
        var $results = $('#ara-analysis-results');

        $btn.prop('disabled', true).hide();
        $spinner.show();

        $.post(ajaxUrl, {
            action: 'ara_run_site_analysis',
            nonce: nonce
        }, function(res) {
            $spinner.hide();
            if (!res.success) {
                $btn.show().prop('disabled', false);
                showStatus('#ara-analysis-results', '✗ ' + (res.data && res.data.message || 'Analysis failed.'), 'error');
                $results.show();
                return;
            }

            var d = res.data;
            renderReadiness(d.readiness);
            renderEnvironment(d.sections.environment);
            renderTheme(d.sections.theme);
            renderAnatomy(d.sections.anatomy);
            renderBuilder(d.sections.page_builder);
            renderPlugins(d.sections.plugins);
            renderDocs(d.sections.documentation);
            renderPerms(d.sections.permissions);
            renderAiSummary(d.ai_summary);

            $results.slideDown(400);
        }).fail(function() {
            $spinner.hide();
            $btn.show().prop('disabled', false);
            alert('Connection failed — could not analyze site.');
        });
    }

    $(document).on('click', '#ara-run-analysis, #ara-rerun-analysis', function() {
        runSiteAnalysis();
    });

    // Proceed button — jump to Import tab.
    $(document).on('click', '#ara-proceed-import', function() {
        var $importLink = $('a.ara-nav-link[data-tab="import"]');
        if ($importLink.length) {
            $importLink[0].click();
        } else {
            window.location.href = adminUrl('admin.php?page=ara-dashboard&tab=import');
        }
    });

    // Collapsible AI summary.
    $(document).on('click', '#ara-summary-toggle', function() {
        var $body = $('#ara-summary-body');
        var $icon = $(this).find('.ara-collapse-icon');
        $body.slideToggle(200);
        $icon.toggleClass('dashicons-arrow-down-alt2 dashicons-arrow-up-alt2');
    });

    /* ── Render helpers ── */

    function renderReadiness(r) {
        if (!r) return;
        var $ring  = $('#ara-gauge-ring');
        var $pct   = $('#ara-gauge-pct');
        var $label = $('#ara-gauge-label');
        var $list  = $('#ara-readiness-checks');

        $pct.text(r.score + '%');
        $ring.removeClass('ara-level-high ara-level-medium ara-level-low')
             .addClass('ara-level-' + r.level);

        var labels = { high: 'Ready to Repair', medium: 'Mostly Ready', low: 'Action Needed' };
        $label.text(labels[r.level] || '');

        var html = '';
        $.each(r.checks, function(key, chk) {
            var icon = chk.status === 'pass' ? '✓' : (chk.status === 'fail' ? '✗' : chk.status === 'warn' ? '⚠' : 'ℹ');
            var cls  = 'ara-check-' + chk.status;
            html += '<div class="ara-readiness-check ' + cls + '">'
                 +    '<span class="ara-check-icon">' + icon + '</span>'
                 +    '<span class="ara-check-label">' + esc(chk.label) + '</span>'
                 +    '<span class="ara-check-detail">' + esc(chk.detail) + '</span>'
                 +  '</div>';
        });
        $list.html(html);
    }

    function renderEnvironment(env) {
        if (!env) return;
        var html = kv('WordPress', env.wp_version)
                 + kv('PHP', env.php_version)
                 + kv('Site URL', env.site_url)
                 + kv('Analyzed', env.analyzed_at);
        $('#ara-env-grid').html(html);
    }

    function renderTheme(t) {
        if (!t) return;
        var html = kv('Active Theme', t.name + (t.version ? ' v' + t.version : ''));
        if (t.is_child && t.parent_name) {
            html += kv('Parent Theme', t.parent_name + (t.parent_version ? ' v' + t.parent_version : ''));
        }
        html += kv('Template Files', t.template_count + ' files');
        if (t.theme_supports && Object.keys(t.theme_supports).length) {
            var supports = [];
            $.each(t.theme_supports, function(feat, val) {
                if (val) supports.push(feat);
            });
            if (supports.length) {
                html += kv('Theme Supports', supports.join(', '));
            }
        }
        if (t.template_files && t.template_files.length) {
            html += '<div class="ara-kv ara-kv-wide"><strong>Key Templates:</strong> '
                 +  '<span class="ara-tag-list">';
            $.each(t.template_files.slice(0, 15), function(i, f) {
                html += '<span class="ara-tag">' + esc(f) + '</span>';
            });
            if (t.template_count > 15) html += '<span class="ara-tag ara-tag-more">+' + (t.template_count - 15) + ' more</span>';
            html += '</span></div>';
        }
        $('#ara-theme-info').html(html);
    }

    function renderAnatomy(a) {
        if (!a) return;
        var html = '';

        // Region templates.
        if (a.region_templates && Object.keys(a.region_templates).length) {
            html += '<h4>Template Regions</h4><div class="ara-info-grid">';
            $.each(a.region_templates, function(region, tpl) {
                html += kv(region, tpl);
            });
            html += '</div>';
        }

        // Class prefixes.
        if (a.class_prefixes && Object.keys(a.class_prefixes).length) {
            html += '<h4>CSS Class Prefixes</h4><table class="ara-prefix-table"><thead><tr><th>Prefix</th><th>Source</th><th>Count</th></tr></thead><tbody>';
            $.each(a.class_prefixes, function(prefix, info) {
                var source = (typeof info === 'object') ? (info.source || info.origin || '—') : info;
                var count  = (typeof info === 'object') ? (info.count || '—') : '—';
                html += '<tr><td><code>' + esc(prefix) + '</code></td><td>' + esc(source) + '</td><td>' + esc(count) + '</td></tr>';
            });
            html += '</tbody></table>';
        }

        // Template parts.
        if (a.template_parts && a.template_parts.length) {
            html += '<h4>Template Parts</h4><span class="ara-tag-list">';
            $.each(a.template_parts, function(i, p) {
                html += '<span class="ara-tag">' + esc(p) + '</span>';
            });
            html += '</span>';
        }

        // Companion plugins.
        if (a.companion_plugins && a.companion_plugins.length) {
            html += '<h4>Companion Plugins</h4><ul class="ara-list">';
            $.each(a.companion_plugins, function(i, p) {
                html += '<li>' + esc(typeof p === 'string' ? p : p.name || p.slug || JSON.stringify(p)) + '</li>';
            });
            html += '</ul>';
        }

        // Hooks.
        if (a.hooks_detected && a.hooks_detected.length) {
            html += '<h4>Hooks Detected</h4><span class="ara-tag-list">';
            $.each(a.hooks_detected.slice(0, 20), function(i, h) {
                html += '<span class="ara-tag">' + esc(h) + '</span>';
            });
            if (a.hooks_detected.length > 20) html += '<span class="ara-tag ara-tag-more">+' + (a.hooks_detected.length - 20) + ' more</span>';
            html += '</span>';
        }

        $('#ara-anatomy-info').html(html || '<p class="ara-muted">No theme anatomy data available.</p>');
    }

    function renderBuilder(b) {
        if (!b || !b.active) {
            return; // Leave section hidden.
        }
        var $section = $('#ara-builder-section').show();
        var html = kv('Builder', b.active + (b.version ? ' v' + b.version : ''));
        if (b.has_a11y_api) {
            html += kv('Accessibility API', 'Available ✓');
        }
        if (b.prefixes && b.prefixes.length) {
            html += kv('CSS Prefixes', b.prefixes.join(', '));
        }
        if (b.shortcodes && b.shortcodes.length) {
            html += '<div class="ara-kv ara-kv-wide"><strong>Shortcodes:</strong> <span class="ara-tag-list">';
            $.each(b.shortcodes.slice(0, 15), function(i, s) {
                html += '<span class="ara-tag">' + esc(s) + '</span>';
            });
            if (b.shortcodes.length > 15) html += '<span class="ara-tag ara-tag-more">+' + (b.shortcodes.length - 15) + ' more</span>';
            html += '</span></div>';
        }
        if (b.structure && Object.keys(b.structure).length) {
            html += '<div class="ara-kv ara-kv-wide"><strong>Output Structure:</strong><pre class="ara-code-inline">'
                 +  esc(JSON.stringify(b.structure, null, 2)) + '</pre></div>';
        }
        $('#ara-builder-info').html(html);
    }

    function renderPlugins(p) {
        if (!p) return;
        var html = '';
        var categories = [
            ['page_builders', 'Page Builders'],
            ['form_plugins', 'Form Plugins'],
            ['slider_plugins', 'Slider Plugins'],
            ['menu_plugins', 'Menu Plugins']
        ];
        $.each(categories, function(i, cat) {
            var items = p[cat[0]];
            if (items && items.length) {
                html += '<h4>' + cat[1] + '</h4><ul class="ara-list">';
                $.each(items, function(j, pl) {
                    html += '<li>' + esc(typeof pl === 'string' ? pl : pl.name || pl) + '</li>';
                });
                html += '</ul>';
            }
        });
        if (p.other_count > 0) {
            html += '<p class="ara-muted">' + p.other_count + ' other active plugin(s) detected.</p>';
        }
        if (!html) html = '<p class="ara-muted">No relevant plugins detected.</p>';
        $('#ara-plugins-info').html(html);
    }

    function renderDocs(docs) {
        if (!docs || !docs.files_found || !docs.files_found.length) return;
        var $section = $('#ara-docs-section').show();
        var html = '<p>' + docs.files_found.length + ' file(s) read (' + (docs.total_size || 0) + ' KB total)</p>';
        html += '<ul class="ara-list">';
        $.each(docs.files_found, function(i, f) {
            html += '<li><code>' + esc(f) + '</code></li>';
        });
        html += '</ul>';
        if (docs.summary) {
            html += '<div class="ara-docs-summary"><h4>Summary</h4><pre class="ara-doc-text">' + esc(docs.summary) + '</pre></div>';
        }
        $('#ara-docs-info').html(html);
    }

    function renderPerms(perms) {
        if (!perms) return;
        var html = '';
        $.each(perms, function(key, val) {
            var label = key.replace(/_/g, ' ').replace(/\b\w/g, function(c) { return c.toUpperCase(); });
            var icon  = val ? '<span class="ara-perm-ok">✓</span>' : '<span class="ara-perm-no">✗</span>';
            html += kv(label, icon + ' ' + (val ? 'Yes' : 'No'));
        });
        $('#ara-perms-info').html(html);
    }

    function renderAiSummary(text) {
        if (!text) return;
        $('#ara-ai-summary-text').text(text);
    }

    /* ── Micro-helpers ── */
    function kv(label, value) {
        return '<div class="ara-kv"><strong>' + esc(label) + ':</strong> <span>' + value + '</span></div>';
    }
    function esc(str) {
        if (typeof str !== 'string') str = String(str || '');
        var el = document.createElement('span');
        el.textContent = str;
        return el.innerHTML;
    }

    // Generate child theme scaffold.
    $(document).on('click', '#ara-generate-scaffold, #ara-settings-scaffold', function() {
        if (!confirm('Generate a child theme from the active parent theme? You will need to activate it after creation.')) return;

        var $btn = $(this);
        var resultSelector = $btn.attr('id') === 'ara-generate-scaffold' ? '#ara-context-status' : '#ara-scaffold-result';
        $btn.prop('disabled', true);

        var statusFn = $btn.attr('id') === 'ara-generate-scaffold' ? showStatus : function(sel, msg, type) {
            $(sel).html( (type === 'success' ? '<span style="color:var(--ara-success);">' : '<span style="color:var(--ara-danger);">') + msg + '</span>');
        };

        statusFn(resultSelector, '<span class="ara-spinner"></span> ' + araData.strings.scaffolding);

        $.post(ajaxUrl, {
            action: 'ara_generate_scaffold',
            nonce: nonce
        }, function(res) {
            if (res.success) {
                statusFn(resultSelector, '✓ ' + res.data.message, 'success');
            } else {
                statusFn(resultSelector, '✗ ' + res.data.message, 'error');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            statusFn(resultSelector, '✗ ' + araData.strings.error, 'error');
            $btn.prop('disabled', false);
        });
    });

})(jQuery);
