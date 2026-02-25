<?php
/**
 * Context Analyzer — performs full WordPress ecosystem analysis before fix generation.
 *
 * Analyzes: active theme/child theme, parent theme, template hierarchy,
 * enqueued assets, active plugins (page builders, form plugins, etc.),
 * menu structures, CPTs, widget areas, shortcodes, and known framework patterns.
 *
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Context_Analyzer {

    /**
     * Cached context map.
     *
     * @var array|null
     */
    private $context = null;

    /**
     * Known page builder plugin slugs.
     */
    private $page_builders = array(
        'elementor/elementor.php'                        => 'Elementor',
        'elementor-pro/elementor-pro.php'                => 'Elementor Pro',
        'js_composer/js_composer.php'                    => 'WPBakery Page Builder',
        'beaver-builder-lite-version/fl-builder.php'     => 'Beaver Builder',
        'bb-plugin/fl-builder.php'                       => 'Beaver Builder Pro',
        'divi-builder/divi-builder.php'                  => 'Divi Builder',
        'siteorigin-panels/siteorigin-panels.php'        => 'SiteOrigin Page Builder',
        'oxygen/functions.php'                           => 'Oxygen Builder',
        'brizy/brizy.php'                                => 'Brizy',
        'thrive-visual-editor/thrive-visual-editor.php'  => 'Thrive Architect',
        'generateblocks/plugin.php'                      => 'GenerateBlocks',
    );

    /**
     * Known form plugin slugs.
     */
    private $form_plugins = array(
        'gravityforms/gravityforms.php'                  => 'Gravity Forms',
        'contact-form-7/wp-contact-form-7.php'           => 'Contact Form 7',
        'wpforms-lite/wpforms.php'                       => 'WPForms Lite',
        'wpforms/wpforms.php'                            => 'WPForms Pro',
        'ninja-forms/ninja-forms.php'                    => 'Ninja Forms',
        'formidable/formidable.php'                      => 'Formidable Forms',
        'fluentform/fluentform.php'                      => 'Fluent Forms',
    );

    /**
     * Known slider / carousel plugin slugs.
     */
    private $slider_plugins = array(
        'revslider/revslider.php'                        => 'Slider Revolution',
        'ml-slider/ml-slider.php'                        => 'MetaSlider',
        'smart-slider-3/smart-slider-3.php'              => 'Smart Slider 3',
        'soliloquy/soliloquy.php'                        => 'Soliloquy',
    );

    /**
     * Known menu / navigation enhancer slugs.
     */
    private $menu_plugins = array(
        'megamenu/megamenu.php'                          => 'Max Mega Menu',
        'ubermenu/ubermenu.php'                          => 'UberMenu',
        'responsive-menu/responsive-menu.php'            => 'Responsive Menu',
        'wp-responsive-menu/readme.txt'                  => 'WP Responsive Menu',
    );

    /**
     * Run the full context analysis. Returns a structured context map.
     *
     * @param  bool $force  Re-run even if cached.
     * @return array        Full context map.
     */
    public function analyze( $force = false ) {
        $cached = get_transient( 'ara_context_map' );
        if ( ! $force && $cached ) {
            $this->context = $cached;
            return $this->context;
        }

        $this->context = array(
            'analyzed_at' => current_time( 'mysql' ),
            'wp_version'  => get_bloginfo( 'version' ),
            'php_version' => phpversion(),
            'site_url'    => site_url(),
            'theme'       => $this->analyze_theme(),
            'plugins'     => $this->analyze_plugins(),
            'codebase'    => $this->analyze_codebase(),
            'permissions' => $this->check_permissions(),

            // v3.2 — Deep environment analysis for accurate fix targeting.
            'theme_anatomy'       => $this->analyze_theme_anatomy(),
            'page_builders'       => $this->analyze_page_builder_structure(),
            'selector_origins'    => array(), // Populated on demand via map_selector_origins().
            'theme_documentation' => $this->read_theme_documentation(),
        );

        // Cache for 1 hour.
        set_transient( 'ara_context_map', $this->context, HOUR_IN_SECONDS );

        return $this->context;
    }

    /**
     * Get cached or fresh context map.
     */
    public function get_context() {
        if ( null === $this->context ) {
            $this->analyze();
        }
        return $this->context;
    }

    /**
     * Build a compact text summary for AI consumption.
     *
     * @return string
     */
    public function get_ai_summary() {
        $ctx = $this->get_context();
        $lines = array();

        // Theme info.
        $t = $ctx['theme'];
        $lines[] = "=== THEME CONTEXT ===";
        $lines[] = "Active theme: {$t['name']} (v{$t['version']})";
        if ( $t['is_child_theme'] ) {
            $lines[] = "Parent theme: {$t['parent_name']} (v{$t['parent_version']})";
        } else {
            $lines[] = "WARNING: No child theme active.";
        }
        if ( ! empty( $t['template_files'] ) ) {
            $lines[] = "Template files: " . implode( ', ', array_slice( $t['template_files'], 0, 20 ) );
        }
        if ( ! empty( $t['enqueued_styles'] ) ) {
            $lines[] = "Enqueued styles: " . implode( ', ', array_slice( $t['enqueued_styles'], 0, 15 ) );
        }
        if ( ! empty( $t['enqueued_scripts'] ) ) {
            $lines[] = "Enqueued scripts: " . implode( ', ', array_slice( $t['enqueued_scripts'], 0, 15 ) );
        }
        if ( ! empty( $t['theme_supports'] ) ) {
            $lines[] = "Theme supports: " . implode( ', ', $t['theme_supports'] );
        }

        // Plugin info.
        $p = $ctx['plugins'];
        $lines[] = "";
        $lines[] = "=== ACTIVE PLUGINS ===";
        if ( ! empty( $p['page_builders'] ) ) {
            $lines[] = "Page builders: " . implode( ', ', array_column( $p['page_builders'], 'name' ) );
        }
        if ( ! empty( $p['form_plugins'] ) ) {
            $lines[] = "Form plugins: " . implode( ', ', array_column( $p['form_plugins'], 'name' ) );
        }
        if ( ! empty( $p['slider_plugins'] ) ) {
            $lines[] = "Slider/Carousel plugins: " . implode( ', ', array_column( $p['slider_plugins'], 'name' ) );
        }
        if ( ! empty( $p['menu_plugins'] ) ) {
            $lines[] = "Menu plugins: " . implode( ', ', array_column( $p['menu_plugins'], 'name' ) );
        }
        if ( ! empty( $p['other_plugins'] ) ) {
            $names = array_column( $p['other_plugins'], 'name' );
            $lines[] = "Other active plugins (" . count( $names ) . "): " . implode( ', ', array_slice( $names, 0, 20 ) );
        }

        // Codebase info.
        $c = $ctx['codebase'];
        $lines[] = "";
        $lines[] = "=== CODEBASE CONTEXT ===";
        if ( ! empty( $c['menus'] ) ) {
            $lines[] = "Registered menus: " . implode( ', ', array_keys( $c['menus'] ) );
        }
        if ( ! empty( $c['custom_post_types'] ) ) {
            $lines[] = "Custom post types: " . implode( ', ', $c['custom_post_types'] );
        }
        if ( ! empty( $c['sidebars'] ) ) {
            $lines[] = "Widget areas: " . implode( ', ', array_slice( $c['sidebars'], 0, 10 ) );
        }
        if ( ! empty( $c['shortcodes'] ) ) {
            $lines[] = "Registered shortcodes: " . implode( ', ', array_slice( $c['shortcodes'], 0, 20 ) );
        }
        if ( ! empty( $c['nav_walkers'] ) ) {
            $lines[] = "Custom nav walkers detected: " . implode( ', ', $c['nav_walkers'] );
        }
        if ( ! empty( $c['theme_framework'] ) ) {
            $lines[] = "Theme framework: {$c['theme_framework']}";
        }

        // v3.2 — Deep environment analysis.
        $anatomy = $ctx['theme_anatomy'] ?? array();
        if ( ! empty( $anatomy ) ) {
            $lines[] = "";
            $lines[] = "=== THEME ANATOMY (v3.2) ===";

            // Parent theme identity.
            $parent_info = $anatomy['parent_theme'] ?? array();
            if ( ! empty( $parent_info['name'] ) ) {
                $lines[] = "Parent theme: {$parent_info['name']} (v{$parent_info['version']}) by {$parent_info['author']}";
            }

            // Template regions.
            $regions = $anatomy['region_templates'] ?? array();
            if ( ! empty( $regions ) ) {
                $region_list = array();
                foreach ( $regions as $region => $files ) {
                    $region_list[] = $region . ': ' . implode( ', ', $files );
                }
                $lines[] = "Template regions: " . implode( ' | ', $region_list );
            }

            // Template parts.
            $parts = $anatomy['template_parts'] ?? array();
            if ( ! empty( $parts ) ) {
                foreach ( $parts as $dir => $files ) {
                    $lines[] = "Template parts ({$dir}/): " . implode( ', ', array_slice( $files, 0, 10 ) );
                }
            }

            // Class prefixes — critical for fix targeting.
            $prefixes = $anatomy['class_prefixes'] ?? array();
            if ( ! empty( $prefixes ) ) {
                $prefix_strs = array();
                foreach ( array_slice( $prefixes, 0, 8, true ) as $pfx => $info ) {
                    $prefix_strs[] = $pfx . ' → ' . $info['source'] . ' (' . $info['count'] . 'x)';
                }
                $lines[] = "CSS class prefixes: " . implode( ', ', $prefix_strs );
                $lines[] = "IMPORTANT: Scope CSS fixes under matching parent selectors for specificity.";
            }

            // Companion plugins.
            $companions = $anatomy['companion_plugins'] ?? array();
            if ( ! empty( $companions ) ) {
                $comp_names = array_column( $companions, 'name' );
                $lines[] = "Theme companion plugins: " . implode( ', ', $comp_names );
                $lines[] = "These plugins generate theme-specific HTML/CSS — fix with CSS overrides, not template edits.";
            }

            // Hooks.
            $hooks = $anatomy['hooks_detected'] ?? array();
            $all_hooks = array();
            foreach ( $hooks as $type => $list ) {
                $all_hooks = array_merge( $all_hooks, $list );
            }
            if ( ! empty( $all_hooks ) ) {
                $lines[] = "Theme hooks: " . implode( ', ', array_slice( $all_hooks, 0, 15 ) );
            }
        }

        // Page builder.
        $builder = $ctx['page_builders'] ?? array();
        if ( ! empty( $builder['active_builder'] ) ) {
            $lines[] = "";
            $lines[] = "=== PAGE BUILDER (v3.2) ===";
            $lines[] = "Active builder: " . ucfirst( $builder['active_builder'] ) . " v{$builder['builder_version']}";
            $lines[] = "Builder class prefixes: " . implode( ', ', $builder['class_prefixes'] ?? array() );
            $str = $builder['output_structure'] ?? array();
            if ( ! empty( $str ) ) {
                $struct_parts = array();
                foreach ( $str as $level => $sel ) {
                    $struct_parts[] = $level . '=' . $sel;
                }
                $lines[] = "DOM structure: " . implode( ' → ', $struct_parts );
            }
            $lines[] = "IMPORTANT: Builder elements render dynamically. Use CSS overrides scoped within builder wrappers.";
            if ( 'wpbakery' === $builder['active_builder'] ) {
                $lines[] = "WPBakery: Scope CSS under .vc_row, use setTimeout for JS fixes.";
            } elseif ( 'elementor' === $builder['active_builder'] ) {
                $lines[] = "Elementor: Scope CSS under .elementor, use setTimeout for JS fixes.";
            }

            if ( ! empty( $builder['shortcodes'] ) ) {
                $lines[] = "Builder shortcodes (" . count( $builder['shortcodes'] ) . "): " . implode( ', ', array_slice( $builder['shortcodes'], 0, 15 ) );
            }
        }

        // Selector origins summary.
        $origins = $ctx['selector_origins'] ?? array();
        if ( ! empty( $origins ) ) {
            $lines[] = "";
            $lines[] = "=== SELECTOR ORIGINS ===";
            $by_source = array();
            foreach ( $origins as $class => $info ) {
                $src = $info['source'] ?? 'unknown';
                if ( ! isset( $by_source[ $src ] ) ) $by_source[ $src ] = array();
                $by_source[ $src ][] = '.' . $class;
            }
            foreach ( $by_source as $src => $classes ) {
                $lines[] = ucfirst( $src ) . ": " . implode( ', ', array_slice( $classes, 0, 10 ) );
            }
        }

        // v3.2 — Theme documentation.
        $docs = $ctx['theme_documentation'] ?? array();
        if ( ! empty( $docs['files_found'] ) ) {
            $lines[] = "";
            $lines[] = "=== THEME DOCUMENTATION ===";
            foreach ( $docs['files_found'] as $doc_file ) {
                $lines[] = "Doc: " . $doc_file['file'] . " (" . $doc_file['size_kb'] . " KB)";
            }
            if ( ! empty( $docs['summary'] ) ) {
                $lines[] = "";
                $lines[] = $docs['summary'];
            }
        }

        return implode( "\n", $lines );
    }

    /* ══════════════════════════════════════════════════════════════
       THEME ANALYSIS
       ══════════════════════════════════════════════════════════════ */

    private function analyze_theme() {
        $theme  = wp_get_theme();
        $parent = $theme->parent();

        $data = array(
            'name'           => $theme->get( 'Name' ),
            'version'        => $theme->get( 'Version' ),
            'slug'           => $theme->get_stylesheet(),
            'theme_uri'      => $theme->get( 'ThemeURI' ),
            'is_child_theme' => (bool) $parent,
            'parent_name'    => $parent ? $parent->get( 'Name' ) : '',
            'parent_version' => $parent ? $parent->get( 'Version' ) : '',
            'parent_slug'    => $parent ? $parent->get_template() : '',
            'template_files' => array(),
            'has_functions'  => false,
            'functions_size' => 0,
            'enqueued_styles'  => array(),
            'enqueued_scripts' => array(),
            'theme_supports'   => array(),
            'child_overrides'  => array(),
        );

        // Template files in child theme (or active theme).
        $theme_dir = get_stylesheet_directory();
        $data['template_files'] = $this->scan_template_files( $theme_dir );

        // functions.php info.
        $func_path = $theme_dir . '/functions.php';
        if ( file_exists( $func_path ) ) {
            $data['has_functions']  = true;
            $data['functions_size'] = filesize( $func_path );
        }

        // If child theme, detect which parent templates are overridden.
        if ( $parent ) {
            $parent_dir = get_template_directory();
            $parent_templates = $this->scan_template_files( $parent_dir );
            $child_templates  = $data['template_files'];
            $data['child_overrides'] = array_intersect( $child_templates, $parent_templates );
        }

        // Theme supports.
        $supports_to_check = array(
            'title-tag', 'custom-logo', 'post-thumbnails', 'automatic-feed-links',
            'html5', 'custom-header', 'custom-background', 'menus',
            'widgets', 'editor-styles', 'wp-block-styles', 'responsive-embeds',
            'align-wide', 'dark-editor-style',
        );
        foreach ( $supports_to_check as $feature ) {
            if ( current_theme_supports( $feature ) ) {
                $data['theme_supports'][] = $feature;
            }
        }

        // Enqueued styles/scripts (from registered globals).
        $data['enqueued_styles']  = $this->get_registered_asset_handles( 'styles' );
        $data['enqueued_scripts'] = $this->get_registered_asset_handles( 'scripts' );

        return $data;
    }

    /**
     * Scan a theme directory for template files.
     */
    private function scan_template_files( $dir ) {
        $templates = array();
        $extensions = array( 'php', 'html' );

        if ( ! is_dir( $dir ) ) {
            return $templates;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ( $iterator as $file ) {
            if ( $file->isFile() ) {
                $ext = strtolower( $file->getExtension() );
                if ( in_array( $ext, $extensions, true ) ) {
                    $rel = str_replace( $dir . DIRECTORY_SEPARATOR, '', $file->getPathname() );
                    $rel = str_replace( '\\', '/', $rel );

                    // Skip vendor/node_modules/ada-repair dirs.
                    if ( preg_match( '#(vendor|node_modules|ada-repair)/#', $rel ) ) {
                        continue;
                    }

                    $templates[] = $rel;
                }
            }
        }

        sort( $templates );
        return $templates;
    }

    /**
     * Get registered asset handles.
     */
    private function get_registered_asset_handles( $type ) {
        global $wp_styles, $wp_scripts;

        $handles = array();

        if ( 'styles' === $type && isset( $wp_styles ) && is_object( $wp_styles ) ) {
            $handles = array_keys( $wp_styles->registered );
        } elseif ( 'scripts' === $type && isset( $wp_scripts ) && is_object( $wp_scripts ) ) {
            $handles = array_keys( $wp_scripts->registered );
        }

        sort( $handles );
        return $handles;
    }

    /* ══════════════════════════════════════════════════════════════
       PLUGIN ANALYSIS
       ══════════════════════════════════════════════════════════════ */

    private function analyze_plugins() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $active = get_option( 'active_plugins', array() );
        $all    = get_plugins();

        $result = array(
            'active_count'   => count( $active ),
            'page_builders'  => array(),
            'form_plugins'   => array(),
            'slider_plugins' => array(),
            'menu_plugins'   => array(),
            'companion_plugins' => array(),
            'other_plugins'  => array(),
        );

        foreach ( $active as $plugin_file ) {
            if ( ! isset( $all[ $plugin_file ] ) ) {
                continue;
            }

            $info = $all[ $plugin_file ];
            $entry = array(
                'file'    => $plugin_file,
                'name'    => $info['Name'],
                'version' => $info['Version'],
                'author'  => $info['Author'],
            );

            if ( isset( $this->page_builders[ $plugin_file ] ) ) {
                $entry['category'] = 'page_builder';
                $result['page_builders'][] = $entry;
            } elseif ( isset( $this->form_plugins[ $plugin_file ] ) ) {
                $entry['category'] = 'form';
                $result['form_plugins'][] = $entry;
            } elseif ( isset( $this->slider_plugins[ $plugin_file ] ) ) {
                $entry['category'] = 'slider';
                $result['slider_plugins'][] = $entry;
            } elseif ( isset( $this->menu_plugins[ $plugin_file ] ) ) {
                $entry['category'] = 'menu';
                $result['menu_plugins'][] = $entry;
            } else {
                // Check for theme companion plugins.
                $theme_slug = wp_get_theme()->get_stylesheet();
                $parent_slug = wp_get_theme()->parent() ? wp_get_theme()->get_template() : '';
                if ( stripos( $plugin_file, $theme_slug ) !== false ||
                     ( $parent_slug && stripos( $plugin_file, $parent_slug ) !== false ) ) {
                    $entry['category'] = 'companion';
                    $result['companion_plugins'][] = $entry;
                } else {
                    $entry['category'] = 'other';
                    $result['other_plugins'][] = $entry;
                }
            }
        }

        return $result;
    }

    /**
     * Check if a specific category of plugins is active.
     *
     * @param  string $category One of: page_builders, form_plugins, slider_plugins, menu_plugins.
     * @return bool
     */
    public function has_plugin_category( $category ) {
        $ctx = $this->get_context();
        return ! empty( $ctx['plugins'][ $category ] );
    }

    /**
     * Get list of active plugin names for a category.
     */
    public function get_plugin_names( $category ) {
        $ctx = $this->get_context();
        if ( empty( $ctx['plugins'][ $category ] ) ) {
            return array();
        }
        return array_column( $ctx['plugins'][ $category ], 'name' );
    }

    /* ══════════════════════════════════════════════════════════════
       CODEBASE AWARENESS
       ══════════════════════════════════════════════════════════════ */

    private function analyze_codebase() {
        $data = array(
            'menus'              => $this->get_registered_menus(),
            'custom_post_types'  => $this->get_custom_post_types(),
            'sidebars'           => $this->get_sidebars(),
            'shortcodes'         => $this->get_shortcodes(),
            'nav_walkers'        => $this->detect_nav_walkers(),
            'theme_framework'    => $this->detect_theme_framework(),
            'js_components'      => $this->detect_js_components(),
        );

        return $data;
    }

    /**
     * Get registered navigation menus.
     */
    private function get_registered_menus() {
        $locations = get_registered_nav_menus();
        $assigned  = get_nav_menu_locations();
        $menus     = array();

        foreach ( $locations as $slug => $description ) {
            $menu_id   = isset( $assigned[ $slug ] ) ? $assigned[ $slug ] : 0;
            $menu_obj  = $menu_id ? wp_get_nav_menu_object( $menu_id ) : null;
            $menus[ $slug ] = array(
                'description' => $description,
                'assigned'    => (bool) $menu_obj,
                'menu_name'   => $menu_obj ? $menu_obj->name : '',
                'item_count'  => $menu_obj ? wp_count_terms( 'nav_menu', array( 'hide_empty' => false ) ) : 0,
            );
        }

        return $menus;
    }

    /**
     * Get custom (non-built-in) post types.
     */
    private function get_custom_post_types() {
        $builtin = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'wp_block',
                          'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation',
                          'custom_css', 'customize_changeset', 'oembed_cache', 'user_request',
                          'wp_font_family', 'wp_font_face', 'ada_audit_run' );

        $all = get_post_types( array( 'public' => true ), 'names' );
        $custom = array_diff( array_values( $all ), $builtin );

        return array_values( $custom );
    }

    /**
     * Get registered sidebars / widget areas.
     */
    private function get_sidebars() {
        global $wp_registered_sidebars;
        $names = array();

        if ( ! empty( $wp_registered_sidebars ) ) {
            foreach ( $wp_registered_sidebars as $sidebar ) {
                $names[] = $sidebar['name'];
            }
        }

        return $names;
    }

    /**
     * Get all registered shortcodes.
     */
    private function get_shortcodes() {
        global $shortcode_tags;
        if ( empty( $shortcode_tags ) ) {
            return array();
        }
        $tags = array_keys( $shortcode_tags );
        sort( $tags );
        return $tags;
    }

    /**
     * Detect custom navigation walkers by scanning theme files.
     */
    private function detect_nav_walkers() {
        $walkers = array();
        $dirs    = array( get_stylesheet_directory() );

        if ( wp_get_theme()->parent() ) {
            $dirs[] = get_template_directory();
        }

        foreach ( $dirs as $dir ) {
            $files = glob( $dir . '/*.php' );
            if ( ! $files ) {
                continue;
            }
            foreach ( $files as $file ) {
                $content = file_get_contents( $file ); // phpcs:ignore
                if ( preg_match_all( '/class\s+(\w+)\s+extends\s+Walker_Nav_Menu/i', $content, $matches ) ) {
                    $walkers = array_merge( $walkers, $matches[1] );
                }
            }
        }

        return array_unique( $walkers );
    }

    /**
     * Detect known theme frameworks.
     */
    private function detect_theme_framework() {
        $theme_dir = get_template_directory();

        // Genesis.
        if ( file_exists( $theme_dir . '/lib/init.php' ) ||
             defined( 'GENESIS_LIB_DIR' ) ) {
            return 'Genesis';
        }

        // Underscores (_s).
        if ( file_exists( $theme_dir . '/inc/customizer.php' ) &&
             file_exists( $theme_dir . '/inc/template-tags.php' ) ) {
            $style = file_get_contents( $theme_dir . '/style.css' ); // phpcs:ignore
            if ( stripos( $style, 'underscores' ) !== false || stripos( $style, '_s' ) !== false ) {
                return 'Underscores (_s)';
            }
        }

        // Starter Content theme / Starter theme.
        if ( file_exists( $theme_dir . '/theme.json' ) ) {
            return 'Block Theme (theme.json)';
        }

        // Sage / Roots.
        if ( file_exists( $theme_dir . '/app/setup.php' ) || file_exists( $theme_dir . '/resources/views' ) ) {
            return 'Sage (Roots)';
        }

        // Beans.
        if ( file_exists( $theme_dir . '/lib/api' ) ) {
            return 'Beans';
        }

        // Astra.
        if ( file_exists( $theme_dir . '/inc/class-astra-dynamic-css.php' ) ) {
            return 'Astra';
        }

        // GeneratePress.
        if ( file_exists( $theme_dir . '/inc/class-css.php' ) &&
             stripos( file_get_contents( $theme_dir . '/style.css' ), 'GeneratePress' ) !== false ) { // phpcs:ignore
            return 'GeneratePress';
        }

        return '';
    }

    /**
     * Detect known JS-driven UI component patterns.
     */
    private function detect_js_components() {
        $components = array();
        $theme_dir  = get_stylesheet_directory();

        // Check for common JS files.
        $js_dir = $theme_dir . '/js';
        if ( ! is_dir( $js_dir ) ) {
            $js_dir = $theme_dir . '/assets/js';
        }

        if ( is_dir( $js_dir ) ) {
            $js_files = glob( $js_dir . '/*.js' );
            if ( $js_files ) {
                foreach ( $js_files as $file ) {
                    $content = file_get_contents( $file ); // phpcs:ignore
                    if ( stripos( $content, 'slick' ) !== false ) {
                        $components[] = 'Slick Slider';
                    }
                    if ( stripos( $content, 'swiper' ) !== false ) {
                        $components[] = 'Swiper';
                    }
                    if ( stripos( $content, 'owl.carousel' ) !== false || stripos( $content, 'owlCarousel' ) !== false ) {
                        $components[] = 'Owl Carousel';
                    }
                    if ( stripos( $content, 'lightbox' ) !== false || stripos( $content, 'fancybox' ) !== false ) {
                        $components[] = 'Lightbox/Fancybox';
                    }
                    if ( stripos( $content, 'accordion' ) !== false ) {
                        $components[] = 'Accordion';
                    }
                    if ( stripos( $content, 'modal' ) !== false || stripos( $content, 'dialog' ) !== false ) {
                        $components[] = 'Modal/Dialog';
                    }
                    if ( stripos( $content, 'tabs' ) !== false && stripos( $content, 'tabpanel' ) !== false ) {
                        $components[] = 'Tabs';
                    }
                }
            }
        }

        return array_unique( $components );
    }

    /* ══════════════════════════════════════════════════════════════
       PERMISSION DIAGNOSTICS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Check file system permissions.
     */
    private function check_permissions() {
        $result = array(
            'child_theme_exists'   => false,
            'child_theme_writable' => false,
            'repair_dir_exists'    => false,
            'repair_dir_writable'  => false,
            'can_create_files'     => false,
            'details'              => array(),
        );

        $theme = wp_get_theme();

        // Child theme?
        if ( $theme->parent() ) {
            $result['child_theme_exists'] = true;
            $child_dir = get_stylesheet_directory();

            if ( is_writable( $child_dir ) ) {
                $result['child_theme_writable'] = true;
            } else {
                $result['details'][] = sprintf(
                    __( 'Child theme directory is not writable: %s', 'ada-repair' ),
                    $child_dir
                );
            }

            // Repair dir.
            $repair_dir = $child_dir . '/ada-repair';
            if ( is_dir( $repair_dir ) ) {
                $result['repair_dir_exists'] = true;
                $result['repair_dir_writable'] = is_writable( $repair_dir );
                if ( ! $result['repair_dir_writable'] ) {
                    $result['details'][] = sprintf(
                        __( 'Repair directory exists but is not writable: %s', 'ada-repair' ),
                        $repair_dir
                    );
                }
            }

            // Test file creation.
            $result['can_create_files'] = $this->test_file_creation( $child_dir );
        } else {
            $result['details'][] = __( 'No child theme is active. A child theme is required.', 'ada-repair' );
        }

        return $result;
    }

    /**
     * Test write access by attempting to create and delete a temp file.
     *
     * @return bool
     */
    public function test_file_creation( $dir = null ) {
        if ( null === $dir ) {
            $theme = wp_get_theme();
            if ( ! $theme->parent() ) {
                return false;
            }
            $dir = get_stylesheet_directory();
        }

        $test_file = trailingslashit( $dir ) . '.ara-write-test-' . wp_generate_uuid4() . '.tmp';

        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        if ( ! $wp_filesystem ) {
            return false;
        }

        $written = $wp_filesystem->put_contents( $test_file, 'ARA write test', FS_CHMOD_FILE );
        if ( $written ) {
            $wp_filesystem->delete( $test_file );
            return true;
        }

        return false;
    }

    /* ══════════════════════════════════════════════════════════════
       BOTTLENECK SAFEGUARDS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Evaluate overfitting risk — does the theme have unconventional structure?
     *
     * @return array  Risk assessment with score and reasons.
     */
    public function assess_overfitting_risk() {
        $ctx   = $this->get_context();
        $risk  = 0.0;
        $reasons = array();

        // No child theme = higher risk.
        if ( ! $ctx['theme']['is_child_theme'] ) {
            $risk += 0.3;
            $reasons[] = 'No child theme active';
        }

        // Non-standard theme framework.
        $framework = $ctx['codebase']['theme_framework'];
        if ( empty( $framework ) ) {
            $risk += 0.1;
            $reasons[] = 'Unknown theme framework';
        } elseif ( in_array( $framework, array( 'Sage (Roots)', 'Beans' ), true ) ) {
            $risk += 0.15;
            $reasons[] = "Non-standard framework: {$framework}";
        }

        // Very few template files (might be block theme or highly dynamic).
        $template_count = count( $ctx['theme']['template_files'] );
        if ( $template_count < 3 ) {
            $risk += 0.1;
            $reasons[] = "Very few template files ({$template_count})";
        }

        // Block theme (theme.json) — different architecture.
        if ( 'Block Theme (theme.json)' === $framework ) {
            $risk += 0.1;
            $reasons[] = 'Block theme architecture requires different fix strategies';
        }

        return array(
            'score'   => min( 1.0, $risk ),
            'level'   => $risk >= 0.3 ? 'high' : ( $risk >= 0.15 ? 'medium' : 'low' ),
            'reasons' => $reasons,
        );
    }

    /**
     * Assess plugin conflict risk for a given finding.
     *
     * @param  array $finding  A finding array.
     * @return array           Risk assessment.
     */
    public function assess_plugin_conflict_risk( $finding ) {
        $ctx    = $this->get_context();
        $risk   = 0.0;
        $reasons = array();
        $selector = isset( $finding['selector'] ) ? strtolower( $finding['selector'] ) : '';
        $description = isset( $finding['description'] ) ? strtolower( $finding['description'] ) : '';
        $combined = $selector . ' ' . $description;

        // Page builder elements.
        if ( ! empty( $ctx['plugins']['page_builders'] ) ) {
            $builder_keywords = array(
                'elementor' => array( '.elementor', 'e-', 'eicon' ),
                'wpbakery'  => array( '.vc_', '.wpb_', 'js_composer' ),
                'beaver'    => array( '.fl-', 'fl-builder' ),
                'divi'      => array( '.et_', '.et-', 'et_pb' ),
            );
            foreach ( $builder_keywords as $builder => $keywords ) {
                foreach ( $keywords as $kw ) {
                    if ( stripos( $combined, $kw ) !== false ) {
                        $risk += 0.3;
                        $reasons[] = "Selector matches {$builder} page builder elements";
                        break 2;
                    }
                }
            }
        }

        // Form plugin elements.
        if ( ! empty( $ctx['plugins']['form_plugins'] ) ) {
            $form_keywords = array( 'gform', 'wpcf7', 'wpforms', 'nf-', 'frm_', 'fluentform' );
            foreach ( $form_keywords as $kw ) {
                if ( stripos( $combined, $kw ) !== false ) {
                    $risk += 0.2;
                    $reasons[] = 'Selector matches form plugin elements';
                    break;
                }
            }
        }

        // Slider/Carousel elements.
        if ( ! empty( $ctx['plugins']['slider_plugins'] ) ) {
            $slider_keywords = array( '.rev-', '.rs-', 'revslider', 'smart-slider', 'metaslider' );
            foreach ( $slider_keywords as $kw ) {
                if ( stripos( $combined, $kw ) !== false ) {
                    $risk += 0.25;
                    $reasons[] = 'Selector matches slider plugin elements';
                    break;
                }
            }
        }

        // Menu plugin elements.
        if ( ! empty( $ctx['plugins']['menu_plugins'] ) ) {
            $menu_keywords = array( 'megamenu', 'ubermenu', 'responsive-menu' );
            foreach ( $menu_keywords as $kw ) {
                if ( stripos( $combined, $kw ) !== false ) {
                    $risk += 0.2;
                    $reasons[] = 'Selector matches menu plugin elements';
                    break;
                }
            }
        }

        return array(
            'score'   => min( 1.0, $risk ),
            'level'   => $risk >= 0.3 ? 'high' : ( $risk >= 0.15 ? 'medium' : 'low' ),
            'reasons' => $reasons,
            'recommendation' => $risk >= 0.3
                ? 'Use scoped CSS override instead of structural change'
                : '',
        );
    }

    /* ══════════════════════════════════════════════════════════════
       v3.2 — DEEP ENVIRONMENT ANALYSIS
       Theme anatomy, page builder structure, and selector origin mapping.
       ══════════════════════════════════════════════════════════════ */

    /**
     * Analyze the full theme anatomy — parent + child template hierarchy,
     * template parts, region rendering, hooks, and class prefix ownership.
     *
     * @return array Deep theme anatomy map.
     */
    private function analyze_theme_anatomy() {
        $theme      = wp_get_theme();
        $parent     = $theme->parent();
        $child_dir  = get_stylesheet_directory();
        $parent_dir = get_template_directory();

        $anatomy = array(
            'parent_theme'      => array(
                'name'    => $parent ? $parent->get( 'Name' ) : $theme->get( 'Name' ),
                'slug'    => $parent ? $parent->get_template() : $theme->get_stylesheet(),
                'version' => $parent ? $parent->get( 'Version' ) : $theme->get( 'Version' ),
                'uri'     => $parent ? $parent->get( 'ThemeURI' ) : $theme->get( 'ThemeURI' ),
                'author'  => $parent ? $parent->get( 'Author' ) : $theme->get( 'Author' ),
            ),
            'template_map'      => array(), // template file → region/purpose mapping.
            'region_templates'  => array(), // region → list of template files that render it.
            'class_prefixes'    => array(), // detected CSS class prefixes → source.
            'template_parts'    => array(), // template-parts/ subdirectory map.
            'hooks_detected'    => array(), // action/filter hooks found in theme files.
            'companion_plugins' => array(), // theme-specific companion plugins.
            'enqueued_assets'   => array(), // scripts/styles with source file info.
        );

        // 1. Map parent theme template files to regions.
        $scan_dir = $parent ? $parent_dir : $child_dir;
        $anatomy['template_map']     = $this->map_templates_to_regions( $scan_dir );
        $anatomy['region_templates'] = $this->build_region_template_index( $anatomy['template_map'] );
        $anatomy['template_parts']   = $this->scan_template_parts( $scan_dir );

        // 2. Detect CSS class prefixes used by the theme.
        $anatomy['class_prefixes'] = $this->detect_class_prefixes( $scan_dir );

        // 3. Detect companion plugins for this theme.
        $anatomy['companion_plugins'] = $this->detect_companion_plugins();

        // 4. Scan for hooks in key template files.
        $anatomy['hooks_detected'] = $this->scan_theme_hooks( $scan_dir );

        // 5. Map enqueued assets to their source.
        $anatomy['enqueued_assets'] = $this->map_enqueued_assets();

        return $anatomy;
    }

    /**
     * Map each template file to the region it renders.
     *
     * @param  string $dir Theme directory to scan.
     * @return array       file_name => array( 'region', 'purpose', 'renders' ).
     */
    private function map_templates_to_regions( $dir ) {
        $map = array();

        // Known template → region mapping.
        $template_regions = array(
            'header.php'               => array( 'region' => 'header',     'purpose' => 'site_header',     'renders' => array( 'logo', 'navigation', 'search' ) ),
            'footer.php'               => array( 'region' => 'footer',     'purpose' => 'site_footer',     'renders' => array( 'widgets', 'copyright', 'footer-nav' ) ),
            'sidebar.php'              => array( 'region' => 'sidebar',    'purpose' => 'widget_area',     'renders' => array( 'widgets' ) ),
            'index.php'                => array( 'region' => 'content',    'purpose' => 'main_loop',       'renders' => array( 'posts', 'pagination' ) ),
            'single.php'               => array( 'region' => 'content',    'purpose' => 'single_post',     'renders' => array( 'post-content', 'meta', 'comments' ) ),
            'page.php'                 => array( 'region' => 'content',    'purpose' => 'page',            'renders' => array( 'page-content' ) ),
            'archive.php'              => array( 'region' => 'content',    'purpose' => 'archive',         'renders' => array( 'post-list', 'pagination' ) ),
            'search.php'               => array( 'region' => 'content',    'purpose' => 'search_results',  'renders' => array( 'search-form', 'results' ) ),
            'front-page.php'           => array( 'region' => 'content',    'purpose' => 'front_page',      'renders' => array( 'hero', 'sections' ) ),
            'home.php'                 => array( 'region' => 'content',    'purpose' => 'blog_home',       'renders' => array( 'post-list', 'pagination' ) ),
            '404.php'                  => array( 'region' => 'content',    'purpose' => 'error_page',      'renders' => array( 'error-message', 'search-form' ) ),
            'comments.php'             => array( 'region' => 'content',    'purpose' => 'comments',        'renders' => array( 'comment-list', 'comment-form' ) ),
            'searchform.php'           => array( 'region' => 'form',       'purpose' => 'search_form',     'renders' => array( 'search-input', 'submit-button' ) ),
            'functions.php'            => array( 'region' => 'system',     'purpose' => 'theme_setup',     'renders' => array( 'hooks', 'enqueue', 'supports' ) ),
        );

        // Scan directory for template files.
        if ( ! is_dir( $dir ) ) {
            return $map;
        }

        $files = scandir( $dir );
        foreach ( $files as $file ) {
            if ( '.' === $file[0] || ! preg_match( '/\.php$/', $file ) ) {
                continue;
            }

            if ( isset( $template_regions[ $file ] ) ) {
                $map[ $file ] = $template_regions[ $file ];
            } else {
                // Infer region from file content analysis.
                $filepath = $dir . '/' . $file;
                $content  = file_get_contents( $filepath ); // phpcs:ignore
                $map[ $file ] = $this->infer_template_region( $file, $content );
            }
        }

        return $map;
    }

    /**
     * Infer template region/purpose from filename and content patterns.
     *
     * @param  string $filename Template filename.
     * @param  string $content  File content.
     * @return array  region info.
     */
    private function infer_template_region( $filename, $content ) {
        $lower_name    = strtolower( $filename );
        $lower_content = strtolower( $content );
        $region  = 'content';
        $purpose = 'template';
        $renders = array();

        // Filename-based inference.
        if ( strpos( $lower_name, 'header' ) !== false )       { $region = 'header'; $purpose = 'header_part'; }
        elseif ( strpos( $lower_name, 'footer' ) !== false )   { $region = 'footer'; $purpose = 'footer_part'; }
        elseif ( strpos( $lower_name, 'nav' ) !== false )      { $region = 'navigation'; $purpose = 'navigation'; }
        elseif ( strpos( $lower_name, 'sidebar' ) !== false )  { $region = 'sidebar'; $purpose = 'sidebar'; }
        elseif ( strpos( $lower_name, 'modal' ) !== false )    { $region = 'modal'; $purpose = 'modal_dialog'; }
        elseif ( strpos( $lower_name, 'slider' ) !== false || strpos( $lower_name, 'carousel' ) !== false ) {
            $region = 'carousel'; $purpose = 'slider_carousel';
        }
        elseif ( strpos( $lower_name, 'comment' ) !== false )  { $region = 'content'; $purpose = 'comments'; }
        elseif ( strpos( $lower_name, 'widget' ) !== false )   { $region = 'sidebar'; $purpose = 'widget'; }

        // Content-based detection of what it renders.
        if ( strpos( $lower_content, 'wp_nav_menu' ) !== false )     $renders[] = 'navigation';
        if ( strpos( $lower_content, 'get_search_form' ) !== false ) $renders[] = 'search-form';
        if ( strpos( $lower_content, 'the_custom_logo' ) !== false ) $renders[] = 'logo';
        if ( strpos( $lower_content, 'dynamic_sidebar' ) !== false ) $renders[] = 'widgets';
        if ( strpos( $lower_content, 'the_content' ) !== false )     $renders[] = 'content';
        if ( strpos( $lower_content, 'the_post_thumbnail' ) !== false ) $renders[] = 'featured-image';
        if ( strpos( $lower_content, 'comments_template' ) !== false )  $renders[] = 'comments';
        if ( strpos( $lower_content, 'wp_link_pages' ) !== false )      $renders[] = 'pagination';
        if ( preg_match( '/class=["\'][^"\']*slider|carousel|swiper/i', $content ) ) $renders[] = 'slider';

        return array(
            'region'  => $region,
            'purpose' => $purpose,
            'renders' => $renders,
        );
    }

    /**
     * Build an inverted index: region → template files.
     *
     * @param  array $template_map From map_templates_to_regions().
     * @return array region => array of template filenames.
     */
    private function build_region_template_index( $template_map ) {
        $index = array();
        foreach ( $template_map as $file => $info ) {
            $r = $info['region'];
            if ( ! isset( $index[ $r ] ) ) {
                $index[ $r ] = array();
            }
            $index[ $r ][] = $file;
        }
        return $index;
    }

    /**
     * Scan template-parts/ and similar directories.
     *
     * @param  string $dir Theme root directory.
     * @return array  Nested list of template parts grouped by folder.
     */
    private function scan_template_parts( $dir ) {
        $parts = array();

        $subdirs = array( 'template-parts', 'templates', 'partials', 'inc', 'includes', 'lib' );
        foreach ( $subdirs as $subdir ) {
            $sub_path = $dir . '/' . $subdir;
            if ( ! is_dir( $sub_path ) ) {
                continue;
            }

            $files = array();
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $sub_path, RecursiveDirectoryIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
                    $rel = str_replace( $dir . DIRECTORY_SEPARATOR, '', $file->getPathname() );
                    $rel = str_replace( '\\', '/', $rel );
                    $files[] = $rel;
                }
            }

            if ( ! empty( $files ) ) {
                sort( $files );
                $parts[ $subdir ] = $files;
            }
        }

        return $parts;
    }

    /**
     * Detect CSS class prefixes used across the theme.
     * Scans PHP template files for class="..." patterns to extract dominant prefixes.
     *
     * @param  string $dir Theme directory.
     * @return array  prefix => array( 'source', 'count', 'sample_classes' ).
     */
    private function detect_class_prefixes( $dir ) {
        $prefix_counts = array();
        $prefix_samples = array();

        // Scan root PHP files + template-parts.
        $files = glob( $dir . '/*.php' ) ?: array();

        // Also scan template-parts/ and inc/.
        foreach ( array( 'template-parts', 'templates', 'partials', 'inc' ) as $sub ) {
            $sub_path = $dir . '/' . $sub;
            if ( is_dir( $sub_path ) ) {
                $sub_files = glob( $sub_path . '/*.php' ) ?: array();
                $files = array_merge( $files, $sub_files );
                // One level deeper.
                $sub_files2 = glob( $sub_path . '/*/*.php' ) ?: array();
                $files = array_merge( $files, $sub_files2 );
            }
        }

        // Also scan CSS files for class definitions.
        foreach ( array( '', 'css', 'assets/css' ) as $css_sub ) {
            $css_dir = $dir . ( $css_sub ? '/' . $css_sub : '' );
            if ( is_dir( $css_dir ) ) {
                $css_files = glob( $css_dir . '/*.css' ) ?: array();
                $files = array_merge( $files, $css_files );
            }
        }

        foreach ( $files as $filepath ) {
            $content = file_get_contents( $filepath ); // phpcs:ignore

            // Extract class names from class="..." attributes (PHP/HTML).
            preg_match_all( '/class\s*=\s*["\']([^"\']+)/i', $content, $matches );
            foreach ( $matches[1] as $class_list ) {
                $classes = preg_split( '/\s+/', $class_list );
                foreach ( $classes as $class ) {
                    $class = trim( $class );
                    if ( empty( $class ) || strlen( $class ) < 3 ) continue;
                    // Skip PHP variables.
                    if ( strpos( $class, '$' ) !== false || strpos( $class, '<?php' ) !== false ) continue;

                    // Extract prefix (everything before first hyphen or underscore digit).
                    if ( preg_match( '/^([a-zA-Z]+[-_])/', $class, $pfx ) ) {
                        $prefix = strtolower( $pfx[1] );
                        if ( ! isset( $prefix_counts[ $prefix ] ) ) {
                            $prefix_counts[ $prefix ] = 0;
                            $prefix_samples[ $prefix ] = array();
                        }
                        $prefix_counts[ $prefix ]++;
                        if ( count( $prefix_samples[ $prefix ] ) < 5 ) {
                            $prefix_samples[ $prefix ][] = $class;
                        }
                    }
                }
            }

            // Also extract from CSS selectors (.class-name).
            preg_match_all( '/\.([a-zA-Z][a-zA-Z0-9_-]+)/', $content, $css_matches );
            foreach ( $css_matches[1] as $class ) {
                if ( preg_match( '/^([a-zA-Z]+[-_])/', $class, $pfx ) ) {
                    $prefix = strtolower( $pfx[1] );
                    if ( ! isset( $prefix_counts[ $prefix ] ) ) {
                        $prefix_counts[ $prefix ] = 0;
                        $prefix_samples[ $prefix ] = array();
                    }
                    $prefix_counts[ $prefix ]++;
                    if ( count( $prefix_samples[ $prefix ] ) < 5 ) {
                        $prefix_samples[ $prefix ][] = $class;
                    }
                }
            }
        }

        // Only keep prefixes with 3+ occurrences (to filter noise).
        $result = array();
        $theme_slug = basename( $dir );
        $theme_name = wp_get_theme()->parent() ? wp_get_theme()->parent()->get( 'Name' ) : wp_get_theme()->get( 'Name' );

        arsort( $prefix_counts );
        foreach ( $prefix_counts as $prefix => $count ) {
            if ( $count < 3 ) continue;

            // Determine likely source.
            $source = 'theme';
            if ( in_array( $prefix, array( 'vc_', 'vc-', 'wpb_', 'wpb-' ), true ) ) {
                $source = 'wpbakery';
            } elseif ( in_array( $prefix, array( 'elementor-', 'e-' ), true ) ) {
                $source = 'elementor';
            } elseif ( in_array( $prefix, array( 'et_', 'et-', 'et_pb-' ), true ) ) {
                $source = 'divi';
            } elseif ( in_array( $prefix, array( 'fl-' ), true ) ) {
                $source = 'beaver-builder';
            } elseif ( $prefix === 'wp-' || $prefix === 'wp_' ) {
                $source = 'wordpress-core';
            }

            $result[ $prefix ] = array(
                'source'         => $source,
                'count'          => $count,
                'sample_classes' => array_unique( $prefix_samples[ $prefix ] ),
            );
        }

        return $result;
    }

    /**
     * Detect companion plugins for the active theme.
     * Looks for plugins that share naming or author with the parent theme.
     *
     * @return array List of companion plugin info.
     */
    private function detect_companion_plugins() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $active     = get_option( 'active_plugins', array() );
        $all        = get_plugins();
        $theme      = wp_get_theme();
        $parent     = $theme->parent();
        $theme_name = $parent ? $parent->get( 'Name' ) : $theme->get( 'Name' );
        $theme_slug = $parent ? $parent->get_template() : $theme->get_stylesheet();
        $theme_author = $parent ? $parent->get( 'Author' ) : $theme->get( 'Author' );

        $companions = array();

        foreach ( $active as $plugin_file ) {
            if ( ! isset( $all[ $plugin_file ] ) ) continue;
            $info = $all[ $plugin_file ];

            $is_companion = false;
            $reason = '';

            // Name match.
            $plugin_name_lower = strtolower( $info['Name'] );
            $theme_name_lower  = strtolower( $theme_name );
            $theme_slug_lower  = strtolower( $theme_slug );

            if ( stripos( $plugin_name_lower, $theme_slug_lower ) !== false ||
                 stripos( $plugin_name_lower, $theme_name_lower ) !== false ) {
                $is_companion = true;
                $reason = 'name_match';
            }

            // Author match.
            if ( ! $is_companion && ! empty( $theme_author ) ) {
                $plugin_author = strtolower( $info['Author'] );
                $theme_author_lower = strtolower( $theme_author );
                if ( ! empty( $plugin_author ) && stripos( $plugin_author, $theme_author_lower ) !== false ) {
                    $is_companion = true;
                    $reason = 'author_match';
                }
            }

            // Plugin directory slug match.
            if ( ! $is_companion ) {
                $plugin_dir = dirname( $plugin_file );
                if ( stripos( $plugin_dir, $theme_slug_lower ) !== false ) {
                    $is_companion = true;
                    $reason = 'directory_match';
                }
            }

            if ( $is_companion ) {
                // Scan plugin for class prefix patterns.
                $plugin_dir_path = WP_PLUGIN_DIR . '/' . dirname( $plugin_file );
                $plugin_classes  = $this->scan_plugin_class_prefixes( $plugin_dir_path );

                $companions[] = array(
                    'file'           => $plugin_file,
                    'name'           => $info['Name'],
                    'version'        => $info['Version'],
                    'author'         => $info['Author'],
                    'match_reason'   => $reason,
                    'class_prefixes' => $plugin_classes,
                );
            }
        }

        return $companions;
    }

    /**
     * Scan a plugin directory for CSS class prefixes it uses.
     *
     * @param  string $dir Plugin directory path.
     * @return array       Detected class prefixes.
     */
    private function scan_plugin_class_prefixes( $dir ) {
        $prefixes = array();
        if ( ! is_dir( $dir ) ) return $prefixes;

        // Only scan top-level PHP files + common output dirs (max depth 2).
        $scan_patterns = array(
            $dir . '/*.php',
            $dir . '/includes/*.php',
            $dir . '/public/*.php',
            $dir . '/templates/*.php',
            $dir . '/assets/css/*.css',
            $dir . '/css/*.css',
        );

        $all_files = array();
        foreach ( $scan_patterns as $pattern ) {
            $found = glob( $pattern ) ?: array();
            $all_files = array_merge( $all_files, $found );
        }

        $class_counts = array();
        foreach ( $all_files as $filepath ) {
            $content = file_get_contents( $filepath ); // phpcs:ignore
            preg_match_all( '/\.([a-zA-Z][a-zA-Z0-9_-]+)/', $content, $matches );
            foreach ( $matches[1] as $class ) {
                if ( preg_match( '/^([a-zA-Z]+[-_])/', $class, $pfx ) ) {
                    $p = strtolower( $pfx[1] );
                    $class_counts[ $p ] = ( $class_counts[ $p ] ?? 0 ) + 1;
                }
            }
        }

        // Return prefixes with 5+ occurrences.
        foreach ( $class_counts as $prefix => $count ) {
            if ( $count >= 5 ) {
                $prefixes[] = $prefix;
            }
        }

        return $prefixes;
    }

    /**
     * Scan theme template files for action/filter hooks.
     *
     * @param  string $dir Theme directory.
     * @return array       Categorized hooks.
     */
    private function scan_theme_hooks( $dir ) {
        $hooks = array(
            'header_hooks' => array(),
            'footer_hooks' => array(),
            'content_hooks' => array(),
            'custom_hooks' => array(),
        );

        $region_files = array(
            'header_hooks'  => array( 'header.php', 'header-*.php' ),
            'footer_hooks'  => array( 'footer.php', 'footer-*.php' ),
            'content_hooks' => array( 'single.php', 'page.php', 'index.php', 'archive.php' ),
        );

        foreach ( $region_files as $key => $patterns ) {
            foreach ( $patterns as $pattern ) {
                $files = glob( $dir . '/' . $pattern ) ?: array();
                foreach ( $files as $filepath ) {
                    $content = file_get_contents( $filepath ); // phpcs:ignore
                    // Find do_action() calls.
                    if ( preg_match_all( "/do_action\(\s*['\"]([^'\"]+)/", $content, $matches ) ) {
                        $hooks[ $key ] = array_merge( $hooks[ $key ], $matches[1] );
                    }
                }
            }
        }

        // Scan functions.php for custom hooks.
        $func_path = $dir . '/functions.php';
        if ( file_exists( $func_path ) ) {
            $content = file_get_contents( $func_path ); // phpcs:ignore
            if ( preg_match_all( "/do_action\(\s*['\"]([^'\"]+)/", $content, $matches ) ) {
                $hooks['custom_hooks'] = array_merge( $hooks['custom_hooks'], $matches[1] );
            }
        }

        // Deduplicate.
        foreach ( $hooks as $key => &$list ) {
            $list = array_unique( $list );
        }

        return $hooks;
    }

    /**
     * Map enqueued scripts and styles to their source files.
     *
     * @return array handle => array( 'src', 'version', 'origin' ).
     */
    private function map_enqueued_assets() {
        global $wp_styles, $wp_scripts;
        $assets = array();
        $theme_url  = get_template_directory_uri();
        $child_url  = get_stylesheet_directory_uri();
        $plugin_url = plugins_url();

        $sources = array();
        if ( isset( $wp_styles ) && is_object( $wp_styles ) ) {
            foreach ( $wp_styles->registered as $handle => $dep ) {
                $sources[ $handle ] = array( 'type' => 'css', 'src' => $dep->src, 'ver' => $dep->ver );
            }
        }
        if ( isset( $wp_scripts ) && is_object( $wp_scripts ) ) {
            foreach ( $wp_scripts->registered as $handle => $dep ) {
                $sources[ $handle ] = array( 'type' => 'js', 'src' => $dep->src, 'ver' => $dep->ver );
            }
        }

        foreach ( $sources as $handle => $info ) {
            $src = $info['src'];
            if ( empty( $src ) ) continue;

            $origin = 'unknown';
            if ( strpos( $src, $child_url ) !== false ) {
                $origin = 'child_theme';
            } elseif ( strpos( $src, $theme_url ) !== false ) {
                $origin = 'parent_theme';
            } elseif ( strpos( $src, $plugin_url ) !== false ) {
                // Try to identify which plugin.
                $relative = str_replace( $plugin_url . '/', '', $src );
                $plugin_slug = explode( '/', $relative )[0];
                $origin = 'plugin:' . $plugin_slug;
            } elseif ( strpos( $src, '/wp-includes/' ) !== false ) {
                $origin = 'wordpress_core';
            }

            $assets[ $handle ] = array(
                'type'    => $info['type'],
                'src'     => $src,
                'version' => $info['ver'],
                'origin'  => $origin,
            );
        }

        return $assets;
    }

    /* ══════════════════════════════════════════════════════════════
       v3.2 — PAGE BUILDER STRUCTURE ANALYSIS
       ══════════════════════════════════════════════════════════════ */

    /**
     * Analyze active page builder — shortcodes, class prefixes, rendering architecture.
     *
     * @return array Page builder analysis.
     */
    private function analyze_page_builder_structure() {
        $ctx     = array(
            'active_builder'    => '',
            'builder_version'   => '',
            'class_prefixes'    => array(),
            'shortcodes'        => array(),
            'renders_in'        => '',  // 'frontend', 'backend', 'both'.
            'output_structure'  => array(), // How the builder wraps content.
            'accessibility_api' => false,   // Does the builder have a11y support?
        );

        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // ── WPBakery / JS Composer ──
        if ( is_plugin_active( 'js_composer/js_composer.php' ) || defined( 'WPB_VC_VERSION' ) ) {
            $ctx['active_builder']    = 'wpbakery';
            $ctx['builder_version']   = defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : '';
            $ctx['class_prefixes']    = array( 'vc_', 'vc-', 'wpb_', 'wpb-' );
            $ctx['renders_in']        = 'frontend';
            $ctx['accessibility_api'] = false;
            $ctx['output_structure']  = array(
                'row'       => 'div.vc_row',
                'column'    => 'div.wpb_column.vc_column_container',
                'inner'     => 'div.vc_column-inner > div.wpb_wrapper',
                'element'   => 'div.wpb_content_element',
            );
            // Detect registered WPBakery shortcodes.
            global $shortcode_tags;
            if ( ! empty( $shortcode_tags ) ) {
                $vc_shortcodes = array();
                foreach ( array_keys( $shortcode_tags ) as $tag ) {
                    if ( strpos( $tag, 'vc_' ) === 0 || strpos( $tag, 'grve_' ) === 0 ) {
                        $vc_shortcodes[] = $tag;
                    }
                }
                $ctx['shortcodes'] = $vc_shortcodes;
            }
        }

        // ── Elementor ──
        if ( is_plugin_active( 'elementor/elementor.php' ) || defined( 'ELEMENTOR_VERSION' ) ) {
            $ctx['active_builder']    = 'elementor';
            $ctx['builder_version']   = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '';
            $ctx['class_prefixes']    = array( 'elementor-', 'e-' );
            $ctx['renders_in']        = 'frontend';
            $ctx['accessibility_api'] = true;
            $ctx['output_structure']  = array(
                'section'  => 'section.elementor-section',
                'column'   => 'div.elementor-column',
                'widget'   => 'div.elementor-widget-wrap > div.elementor-element',
            );
        }

        // ── Divi ──
        if ( is_plugin_active( 'divi-builder/divi-builder.php' ) || defined( 'ET_BUILDER_VERSION' ) ||
             ( function_exists( 'et_setup_theme' ) ) ) {
            $ctx['active_builder']    = 'divi';
            $ctx['builder_version']   = defined( 'ET_BUILDER_VERSION' ) ? ET_BUILDER_VERSION : '';
            $ctx['class_prefixes']    = array( 'et_', 'et-', 'et_pb_' );
            $ctx['renders_in']        = 'frontend';
            $ctx['accessibility_api'] = false;
            $ctx['output_structure']  = array(
                'section' => 'div.et_pb_section',
                'row'     => 'div.et_pb_row',
                'column'  => 'div.et_pb_column',
                'module'  => 'div.et_pb_module',
            );
        }

        // ── Beaver Builder ──
        if ( is_plugin_active( 'bb-plugin/fl-builder.php' ) || is_plugin_active( 'beaver-builder-lite-version/fl-builder.php' ) ||
             defined( 'FL_BUILDER_VERSION' ) ) {
            $ctx['active_builder']    = 'beaver-builder';
            $ctx['builder_version']   = defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : '';
            $ctx['class_prefixes']    = array( 'fl-' );
            $ctx['renders_in']        = 'frontend';
            $ctx['accessibility_api'] = true;
            $ctx['output_structure']  = array(
                'row'    => 'div.fl-row',
                'column' => 'div.fl-col',
                'module' => 'div.fl-module',
            );
        }

        return $ctx;
    }

    /* ══════════════════════════════════════════════════════════════
       v3.2 — SELECTOR ORIGIN MAPPING
       Map audit report selectors to their source in the WP ecosystem.
       ══════════════════════════════════════════════════════════════ */

    /**
     * Map an array of selectors/class names to their origin in the theme/builder/plugin stack.
     *
     * Called on demand during fix plan generation.
     *
     * @param  array $selectors       Array of CSS selectors from the audit report.
     * @param  array $pattern_groups  Pattern groups from the automation report.
     * @return array selector_or_class => origin info.
     */
    public function map_selector_origins( $selectors = array(), $pattern_groups = array() ) {
        $ctx = $this->get_context();
        $origins = array();

        // Gather all class prefixes from theme anatomy + page builder.
        $theme_prefixes   = $ctx['theme_anatomy']['class_prefixes'] ?? array();
        $builder_prefixes = $ctx['page_builders']['class_prefixes'] ?? array();
        $builder_name     = $ctx['page_builders']['active_builder'] ?? '';

        // Companion plugin prefixes.
        $companion_map = array();
        foreach ( ( $ctx['theme_anatomy']['companion_plugins'] ?? array() ) as $comp ) {
            foreach ( ( $comp['class_prefixes'] ?? array() ) as $pfx ) {
                $companion_map[ $pfx ] = $comp['name'];
            }
        }

        // Collect all unique classes from selectors + pattern groups.
        $all_classes = array();
        foreach ( $selectors as $sel ) {
            preg_match_all( '/\.([a-zA-Z][a-zA-Z0-9_-]+)/', $sel, $matches );
            foreach ( $matches[1] as $class ) {
                $all_classes[ $class ] = $sel;
            }
        }
        foreach ( $pattern_groups as $group ) {
            foreach ( ( $group['shared_classes'] ?? array() ) as $class ) {
                $class = ltrim( $class, '.' );
                $all_classes[ $class ] = $group['pattern_id'] ?? '';
            }
        }

        // Map each class to its origin.
        foreach ( $all_classes as $class => $source_context ) {
            $origin = $this->identify_class_origin( $class, $theme_prefixes, $builder_prefixes, $builder_name, $companion_map );
            $origins[ $class ] = $origin;
        }

        // Cache the mapping.
        $this->context['selector_origins'] = $origins;

        return $origins;
    }

    /**
     * Identify the origin of a single CSS class.
     *
     * @param  string $class            CSS class name.
     * @param  array  $theme_prefixes   Theme prefix map.
     * @param  array  $builder_prefixes Builder class prefixes.
     * @param  string $builder_name     Active builder name.
     * @param  array  $companion_map    companion prefix => plugin name.
     * @return array  Origin info.
     */
    private function identify_class_origin( $class, $theme_prefixes, $builder_prefixes, $builder_name, $companion_map ) {
        $lower_class = strtolower( $class );

        // 1. Check page builder prefixes.
        foreach ( $builder_prefixes as $pfx ) {
            if ( strpos( $lower_class, strtolower( $pfx ) ) === 0 ) {
                return array(
                    'source'     => 'page_builder',
                    'builder'    => $builder_name,
                    'prefix'     => $pfx,
                    'fix_target' => 'css_override', // Can't edit builder output directly.
                    'safe_to_override' => true,
                );
            }
        }

        // 2. Check companion plugin prefixes.
        foreach ( $companion_map as $pfx => $plugin_name ) {
            if ( strpos( $lower_class, $pfx ) === 0 ) {
                return array(
                    'source'     => 'companion_plugin',
                    'plugin'     => $plugin_name,
                    'prefix'     => $pfx,
                    'fix_target' => 'css_override_or_js',
                    'safe_to_override' => true,
                );
            }
        }

        // 3. Check theme prefixes.
        foreach ( $theme_prefixes as $pfx => $info ) {
            if ( strpos( $lower_class, $pfx ) === 0 ) {
                return array(
                    'source'     => $info['source'],
                    'prefix'     => $pfx,
                    'count'      => $info['count'],
                    'fix_target' => 'child_theme_override',
                    'safe_to_override' => true,
                );
            }
        }

        // 4. WordPress core classes.
        $wp_prefixes = array( 'wp-', 'wp_', 'menu-item', 'widget-', 'post-', 'page-', 'comment-',
                              'nav-', 'screen-reader', 'alignwide', 'alignfull', 'has-', 'is-' );
        foreach ( $wp_prefixes as $pfx ) {
            if ( strpos( $lower_class, $pfx ) === 0 ) {
                return array(
                    'source'     => 'wordpress_core',
                    'prefix'     => $pfx,
                    'fix_target' => 'css_override',
                    'safe_to_override' => true,
                );
            }
        }

        return array(
            'source'     => 'unknown',
            'fix_target' => 'css_override',
            'safe_to_override' => true,
        );
    }

    /**
     * Get a structured environment summary for fix code generators.
     * Returns the key facts needed to generate accurate, targeted fix code.
     *
     * @return array Compact environment context for code generation.
     */
    public function get_environment_for_fixes() {
        $ctx = $this->get_context();
        $anatomy = $ctx['theme_anatomy'] ?? array();
        $builder = $ctx['page_builders'] ?? array();
        $theme   = $ctx['theme'] ?? array();

        return array(
            // Theme identity.
            'parent_theme_name'   => $anatomy['parent_theme']['name'] ?? $theme['name'] ?? '',
            'parent_theme_slug'   => $anatomy['parent_theme']['slug'] ?? $theme['slug'] ?? '',
            'is_child_theme'      => $theme['is_child_theme'] ?? false,

            // Page builder.
            'has_page_builder'    => ! empty( $builder['active_builder'] ),
            'builder_name'        => $builder['active_builder'] ?? '',
            'builder_prefixes'    => $builder['class_prefixes'] ?? array(),
            'builder_structure'   => $builder['output_structure'] ?? array(),

            // Class prefix ownership (top 10 by count).
            'class_prefixes'      => array_slice( $anatomy['class_prefixes'] ?? array(), 0, 10, true ),

            // Region → template mapping.
            'region_templates'    => $anatomy['region_templates'] ?? array(),

            // Template parts.
            'template_parts'      => $anatomy['template_parts'] ?? array(),

            // Companion plugins.
            'companion_plugins'   => array_column( $anatomy['companion_plugins'] ?? array(), 'name' ),

            // Hooks available for injection.
            'hooks'               => $anatomy['hooks_detected'] ?? array(),

            // Selector origins (populated after map_selector_origins).
            'selector_origins'    => $ctx['selector_origins'] ?? array(),
        );
    }

    /* ══════════════════════════════════════════════════════════════
       v3.2 — THEME DOCUMENTATION READER
       Reads README, docs, changelog, and any documentation files
       from the parent theme, child theme, and companion plugins.
       ══════════════════════════════════════════════════════════════ */

    /**
     * Read theme documentation files for AI comprehension.
     *
     * Scans parent theme, child theme, and companion plugin directories
     * for README, docs, changelog, and knowledge base files.
     *
     * @return array Documentation data: files_found, summary, raw_contents.
     */
    public function read_theme_documentation() {
        $theme      = wp_get_theme();
        $parent     = $theme->parent();
        $child_dir  = get_stylesheet_directory();
        $parent_dir = get_template_directory();

        $result = array(
            'files_found'  => array(),
            'raw_contents' => array(),
            'summary'      => '',
            'total_size'   => 0,
        );

        // Directories to scan.
        $scan_dirs = array();
        if ( $parent ) {
            $scan_dirs['parent_theme'] = $parent_dir;
        }
        $scan_dirs['child_theme'] = $child_dir;

        // Also scan companion plugin directories.
        $anatomy = $this->context['theme_anatomy'] ?? array();
        $companions = $anatomy['companion_plugins'] ?? array();
        foreach ( $companions as $comp ) {
            $comp_dir = WP_PLUGIN_DIR . '/' . dirname( $comp['file'] );
            if ( is_dir( $comp_dir ) ) {
                $scan_dirs[ 'plugin:' . $comp['name'] ] = $comp_dir;
            }
        }

        // Documentation file patterns — order matters (most important first).
        $doc_patterns = array(
            'README.md', 'readme.md', 'README.txt', 'readme.txt',
            'CHANGELOG.md', 'changelog.md', 'CHANGELOG.txt', 'changelog.txt',
            'CHANGES.md', 'changes.md',
            'DOCUMENTATION.md', 'documentation.md',
            'CONTRIBUTING.md', 'contributing.md',
            'docs/README.md', 'docs/readme.md',
            'docs/index.md', 'docs/overview.md',
            'doc/README.md', 'doc/readme.md',
            'ACCESSIBILITY.md', 'accessibility.md',
            'a11y.md',
        );

        // Also look for WP-style readme with headers.
        $wp_readme_patterns = array( 'readme.txt', 'README.txt' );

        $max_total_kb = 200; // Cap total documentation size at 200 KB.
        $total_kb     = 0;

        foreach ( $scan_dirs as $source_label => $dir ) {
            if ( ! is_dir( $dir ) ) {
                continue;
            }

            // Check explicit doc files first.
            foreach ( $doc_patterns as $pattern ) {
                $filepath = $dir . '/' . $pattern;
                if ( ! file_exists( $filepath ) || ! is_readable( $filepath ) ) {
                    continue;
                }

                $size_kb = round( filesize( $filepath ) / 1024, 1 );
                if ( $total_kb + $size_kb > $max_total_kb ) {
                    continue; // Skip to stay within budget.
                }

                $content = file_get_contents( $filepath ); // phpcs:ignore
                if ( empty( $content ) ) {
                    continue;
                }

                // Truncate very large individual files to 50 KB.
                if ( strlen( $content ) > 50 * 1024 ) {
                    $content = substr( $content, 0, 50 * 1024 ) . "\n\n[... truncated at 50 KB ...]";
                }

                $result['files_found'][] = array(
                    'file'    => basename( $filepath ),
                    'path'    => str_replace( ABSPATH, '', $filepath ),
                    'source'  => $source_label,
                    'size_kb' => $size_kb,
                );

                $result['raw_contents'][ $source_label . '/' . $pattern ] = $content;
                $total_kb += $size_kb;
            }

            // Scan for docs/ subdirectory with .md files (deeper scan).
            foreach ( array( 'docs', 'doc', 'documentation' ) as $docs_subdir ) {
                $docs_path = $dir . '/' . $docs_subdir;
                if ( ! is_dir( $docs_path ) ) {
                    continue;
                }

                $md_files = glob( $docs_path . '/*.{md,txt}', GLOB_BRACE ) ?: array();
                foreach ( $md_files as $md_file ) {
                    $base_name = $docs_subdir . '/' . basename( $md_file );
                    // Skip if already captured by explicit patterns.
                    $key = $source_label . '/' . $base_name;
                    if ( isset( $result['raw_contents'][ $key ] ) ) {
                        continue;
                    }

                    $size_kb = round( filesize( $md_file ) / 1024, 1 );
                    if ( $total_kb + $size_kb > $max_total_kb ) {
                        break;
                    }

                    $content = file_get_contents( $md_file ); // phpcs:ignore
                    if ( empty( $content ) ) {
                        continue;
                    }

                    if ( strlen( $content ) > 30 * 1024 ) {
                        $content = substr( $content, 0, 30 * 1024 ) . "\n\n[... truncated ...]";
                    }

                    $result['files_found'][] = array(
                        'file'    => $base_name,
                        'path'    => str_replace( ABSPATH, '', $md_file ),
                        'source'  => $source_label,
                        'size_kb' => $size_kb,
                    );

                    $result['raw_contents'][ $key ] = $content;
                    $total_kb += $size_kb;
                }
            }

            // Parse style.css header for theme description (always useful).
            $style_css = $dir . '/style.css';
            if ( file_exists( $style_css ) ) {
                $header_content = file_get_contents( $style_css, false, null, 0, 8192 ); // phpcs:ignore
                if ( $header_content ) {
                    $style_key = $source_label . '/style.css (header)';
                    // Extract comment block.
                    if ( preg_match( '/\/\*.*?\*\//s', $header_content, $hdr_match ) ) {
                        $result['raw_contents'][ $style_key ] = $hdr_match[0];
                    }
                }
            }
        }

        $result['total_size'] = round( $total_kb, 1 );

        // Build a summary from the documentation for quick display.
        $result['summary'] = $this->summarize_documentation( $result['raw_contents'] );

        return $result;
    }

    /**
     * Build a human-readable summary from raw documentation contents.
     *
     * Extracts key sections: Description, Features, Requirements,
     * Accessibility notes, Version info, and Known Issues.
     *
     * @param  array $raw_contents source/file => content.
     * @return string Summarized documentation text.
     */
    private function summarize_documentation( $raw_contents ) {
        if ( empty( $raw_contents ) ) {
            return 'No theme documentation found.';
        }

        $summary_lines = array();

        foreach ( $raw_contents as $key => $content ) {
            // Skip style.css headers — already captured in theme info.
            if ( strpos( $key, 'style.css' ) !== false ) {
                continue;
            }

            $source_parts = explode( '/', $key, 2 );
            $source       = $source_parts[0];
            $file         = $source_parts[1] ?? $key;

            // Extract headings and first paragraph under each.
            $sections = $this->extract_doc_sections( $content );
            if ( ! empty( $sections ) ) {
                $summary_lines[] = "── {$file} ({$source}) ──";
                foreach ( $sections as $heading => $text ) {
                    // Only include relevant sections.
                    $lower_heading = strtolower( $heading );
                    $relevant = (
                        strpos( $lower_heading, 'description' ) !== false ||
                        strpos( $lower_heading, 'feature' ) !== false ||
                        strpos( $lower_heading, 'require' ) !== false ||
                        strpos( $lower_heading, 'install' ) !== false ||
                        strpos( $lower_heading, 'setup' ) !== false ||
                        strpos( $lower_heading, 'config' ) !== false ||
                        strpos( $lower_heading, 'accessibility' ) !== false ||
                        strpos( $lower_heading, 'a11y' ) !== false ||
                        strpos( $lower_heading, 'structure' ) !== false ||
                        strpos( $lower_heading, 'template' ) !== false ||
                        strpos( $lower_heading, 'hook' ) !== false ||
                        strpos( $lower_heading, 'filter' ) !== false ||
                        strpos( $lower_heading, 'action' ) !== false ||
                        strpos( $lower_heading, 'custom' ) !== false ||
                        strpos( $lower_heading, 'shortcode' ) !== false ||
                        strpos( $lower_heading, 'widget' ) !== false ||
                        strpos( $lower_heading, 'css' ) !== false ||
                        strpos( $lower_heading, 'class' ) !== false ||
                        strpos( $lower_heading, 'known issue' ) !== false ||
                        strpos( $lower_heading, 'changelog' ) !== false ||
                        strpos( $lower_heading, 'version' ) !== false ||
                        strpos( $lower_heading, 'compat' ) !== false ||
                        $heading === 'INTRO' // First content before any heading.
                    );
                    if ( $relevant ) {
                        if ( $heading !== 'INTRO' ) {
                            $summary_lines[] = "  [{$heading}]";
                        }
                        // Truncate long sections.
                        $trimmed = mb_substr( $text, 0, 500 );
                        if ( mb_strlen( $text ) > 500 ) {
                            $trimmed .= '…';
                        }
                        $summary_lines[] = "  " . str_replace( "\n", "\n  ", $trimmed );
                    }
                }
                $summary_lines[] = "";
            }
        }

        return implode( "\n", $summary_lines );
    }

    /**
     * Extract heading → content sections from markdown/text documentation.
     *
     * @param  string $content Raw documentation content.
     * @return array  heading => text content.
     */
    private function extract_doc_sections( $content ) {
        $sections = array();
        $lines    = preg_split( '/\r?\n/', $content );
        $current_heading = 'INTRO';
        $current_text    = array();

        foreach ( $lines as $line ) {
            // Markdown headings: # Heading, ## Heading, ### Heading.
            if ( preg_match( '/^#{1,3}\s+(.+)$/', $line, $m ) ) {
                // Save previous section.
                if ( ! empty( $current_text ) ) {
                    $sections[ $current_heading ] = trim( implode( "\n", $current_text ) );
                }
                $current_heading = trim( $m[1] );
                $current_text    = array();
                continue;
            }

            // WordPress readme.txt style: === Heading === or == Heading ==.
            if ( preg_match( '/^={2,3}\s*(.+?)\s*={2,3}\s*$/', $line, $m ) ) {
                if ( ! empty( $current_text ) ) {
                    $sections[ $current_heading ] = trim( implode( "\n", $current_text ) );
                }
                $current_heading = trim( $m[1] );
                $current_text    = array();
                continue;
            }

            $current_text[] = $line;
        }

        // Save last section.
        if ( ! empty( $current_text ) ) {
            $sections[ $current_heading ] = trim( implode( "\n", $current_text ) );
        }

        return $sections;
    }
}
