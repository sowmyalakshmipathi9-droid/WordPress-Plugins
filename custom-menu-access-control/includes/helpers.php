<?php
if (!defined('ABSPATH')) exit;
add_action('admin_menu', function () {

    // Main menu
    add_menu_page(
        'User Access Control',
        'User Access Control',
        'manage_options',
        'cmac-main',
        'cmac_render_settings_page',
        'dashicons-shield',
        58
    );

    // Submenu → User Roles
    add_submenu_page(
        'cmac-main',
        'User Roles',
        'User Roles',
        'manage_options',
        'cmac-role-manager',
        'cmac_render_role_manager'
    );

    // Hidden edit role page
    add_submenu_page(
        null,
        'Edit Role',
        'Edit Role',
        'manage_options',
        'cmac-edit-role',
        'cmac_render_edit_role'
    );
    
    // Remove auto-added duplicate submenu
    remove_submenu_page('cmac-main', 'cmac-main');

}, 1);

/**
 * Dynamic menu detection
 */
function cmac_get_dynamic_menus() {
    global $menu, $submenu;

    $result = [];
    if (empty($menu) || !is_array($menu)) return $result;

    foreach ($menu as $m) {
        $label = $m[0] ?? '';
        $cap   = $m[1] ?? '';
        $slug  = $m[2] ?? '';

        if (empty($slug) || strpos($slug, 'separator') !== false) continue;

        $result[$slug] = [
            'label' => wp_strip_all_tags($label ?: $slug),
            'capability' => $cap ?: null,
            'submenus' => []
        ];

        if (!empty($submenu[$slug])) {
            foreach ($submenu[$slug] as $sm) {
                $result[$slug]['submenus'][] = [
                    'slug' => $sm[2] ?? '',
                    'label' => wp_strip_all_tags($sm[0] ?? ''),
                    'capability' => $sm[1] ?? null
                ];
            }
        }
    }
    return $result;
}

/**
 * Legacy simple list
 */
function cmac_all_menus() {
    $dynamic = cmac_get_dynamic_menus();
    $out = [];
    foreach ($dynamic as $slug => $data) $out[$slug] = $data['label'];
    return $out;
}

/**
 * Static fallback map
 */
function cmac_get_menu_capability($slug) {
    $map = [
        'index.php' => 'read',
        'edit.php' => 'edit_posts',
        'upload.php' => 'upload_files',
        'edit.php?post_type=page' => 'edit_pages',
        'edit-comments.php' => 'edit_posts',
        'themes.php' => 'switch_themes',
        'plugins.php' => 'activate_plugins',
        'users.php' => 'list_users',
        'tools.php' => 'edit_posts',
        'options-general.php' => 'manage_options',
        'profile.php' => 'read',
        'social-media-share' => 'edit_posts',
        'admin.php?page=ofw-guide-fields' => 'manage_options',
        'edit.php?post_type=acf-field-group' => 'manage_options',
        'graphiql-ide' => 'manage_options',
    ];

    if (isset($map[$slug])) return $map[$slug];

    if (strpos($slug, 'edit.php?post_type=') === 0) {
        $pt = get_post_type_object(str_replace('edit.php?post_type=', '', $slug));
        if ($pt && !empty($pt->cap->edit_posts)) return $pt->cap->edit_posts;
    }

    return 'manage_options';
}

/**
 * Resolve real capability from dynamic → submenu → fallback
 */
function cmac_resolve_capability_for_slug($slug) {
    $dynamic = cmac_get_dynamic_menus();

    if (!empty($dynamic[$slug]['capability']))
        return $dynamic[$slug]['capability'];

    foreach ($dynamic as $d) {
        foreach ($d['submenus'] as $sm) {
            if ($sm['slug'] === $slug && !empty($sm['capability'])) {
                return $sm['capability'];
            }
        }
    }
    return cmac_get_menu_capability($slug);
}

/**
 * Default permissions by capability
 */
function cmac_get_default_role_permissions($role) {
    $dynamic = cmac_get_dynamic_menus();
    $role_obj = get_role($role);
    if (!$role_obj) return [];

    $allowed = [];

    foreach ($dynamic as $parent_slug => $data) {
        $parent_cap = $data['capability'] ?: cmac_get_menu_capability($parent_slug);
        if ($role_obj->has_cap($parent_cap)) $allowed[] = $parent_slug;

        foreach ($data['submenus'] as $sm) {
            $s_cap = $sm['capability'] ?: cmac_get_menu_capability($sm['slug']);
            if ($role_obj->has_cap($s_cap)) $allowed[] = $sm['slug'];
        }
    }
    return array_values(array_unique($allowed));
}
