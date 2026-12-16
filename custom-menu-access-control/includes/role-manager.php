<?php
if (!defined('ABSPATH')) exit;

/**
 * Role Manager UI & actions
 *
 * Responsibilities:
 * - cmac_render_role_manager() — list/create/delete custom roles
 * - cmac_render_edit_role() — edit role display name and capabilities
 *
 * Uses helpers.php for dynamic capability discovery.
 */

/* Role manager main page (subpage callback) */
function cmac_render_role_manager() {
    if (!current_user_can('manage_options')) {
        wp_die('Permission denied');
    }

    $wp_roles = wp_roles();

    // Handle delete
    if (isset($_POST['cmac_delete_role'])) {
        if (!isset($_POST['_cmac_role_nonce']) || !wp_verify_nonce(wp_unslash($_POST['_cmac_role_nonce']), 'cmac_role_action')) {
            echo "<div class='error'><p>Security check failed.</p></div>";
        } else {
            $role_key = sanitize_text_field($_POST['delete_key']);
            // disallow deleting core roles by mistake
            if (!in_array($role_key, ['administrator','editor','author','contributor','subscriber'])) {
                remove_role($role_key);
                echo "<div class='updated'><p>Role deleted successfully!</p></div>";
            } else {
                echo "<div class='error'><p>Cannot delete core role.</p></div>";
            }
        }
    }

    // Handle create
    if (isset($_POST['cmac_create_role'])) {
        if (!isset($_POST['_cmac_role_nonce']) || !wp_verify_nonce(wp_unslash($_POST['_cmac_role_nonce']), 'cmac_role_action')) {
            echo "<div class='error'><p>Security check failed.</p></div>";
        } else {
            $name = sanitize_text_field($_POST['new_role_name']);
            $key  = sanitize_key($_POST['new_role_key']);
            $copy = sanitize_text_field($_POST['copy_role']);

            if (!empty($name) && !empty($key)) {
                $capabilities = $wp_roles->roles[$copy]['capabilities'] ?? [];
                add_role($key, $name, $capabilities);
                echo "<div class='updated'><p>Role created successfully!</p></div>";
            } else {
                echo "<div class='error'><p>Please provide role name and role key.</p></div>";
            }
        }
    }

    $roles = $wp_roles->roles;
    ?>

    <div class="wrap">
        <h1>User Roles</h1>

        <h2>Create New Role</h2>
        <form method="POST" style="margin-bottom:18px;">
            <?php wp_nonce_field('cmac_role_action', '_cmac_role_nonce'); ?>
            <input type="text" name="new_role_name" placeholder="Role Name" required>
            <input type="text" name="new_role_key" placeholder="role_key" required>

            <select name="copy_role">
                <?php foreach ($roles as $key => $data): ?>
                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($data['name']); ?></option>
                <?php endforeach; ?>
            </select>

            <button class="button button-primary" name="cmac_create_role">Create Role</button>
        </form>

        <hr>

        <h2>Existing Custom Roles</h2>

        <?php foreach ($roles as $key => $data): ?>
            <?php if (in_array($key, ['administrator','editor','author','contributor','subscriber'])) continue; ?>

            <div style="margin-bottom:10px;">
                <strong><?php echo esc_html($data['name']); ?></strong>
                <span style="color:#666;">(<?php echo esc_html($key); ?>)</span>

                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=cmac-edit-role&role=' . rawurlencode($key))); ?>" style="margin-left:8px;">
                    Edit
                </a>

                <form method="POST" style="display:inline-block; margin-left:6px;">
                    <?php wp_nonce_field('cmac_role_action', '_cmac_role_nonce'); ?>
                    <input type="hidden" name="delete_key" value="<?php echo esc_attr($key); ?>">
                    <button class="button button-secondary" name="cmac_delete_role">Delete</button>
                </form>
            </div>

        <?php endforeach; ?>

    </div>

    <?php
}

/* Edit role screen (hidden submenu callback) */
function cmac_render_edit_role() {
    if (!current_user_can('manage_options')) {
        wp_die('Permission denied');
    }

    $role_key = isset($_GET['role']) ? sanitize_text_field($_GET['role']) : '';
    if (empty($role_key)) {
        echo '<div class="error"><p>No role selected.</p></div>';
        return;
    }

    $role = get_role($role_key);
    if (!$role) {
        echo '<div class="error"><p>Role not found.</p></div>';
        return;
    }

    // Handle save
    if (isset($_POST['cmac_save_caps'])) {
        if (!isset($_POST['_cmac_edit_nonce']) || !wp_verify_nonce(wp_unslash($_POST['_cmac_edit_nonce']), 'cmac_edit_role')) {
            echo "<div class='error'><p>Security check failed.</p></div>";
        } else {
            // rename display name
            if (!empty($_POST['role_name'])) {
                global $wp_roles;
                $new_name = sanitize_text_field($_POST['role_name']);
                $wp_roles->roles[$role_key]['name'] = $new_name;
                $wp_roles->role_names[$role_key] = $new_name;
                // update in DB
                update_option('wp_user_roles', $wp_roles->roles);
                echo "<div class='updated'><p>Role name updated.</p></div>";
            }

            // Save capabilities: reset then add selected
            foreach ($role->capabilities as $cap => $v) {
                $role->remove_cap($cap);
            }

            if (!empty($_POST['caps']) && is_array($_POST['caps'])) {
                foreach ($_POST['caps'] as $cap => $val) {
                    $role->add_cap(sanitize_text_field($cap));
                }
            }

            echo "<div class='updated'><p>Capabilities saved.</p></div>";
            // refresh role object
            $role = get_role($role_key);
        }
    }

    // Build capability groups: basic WP caps + dynamic menu related caps
    $basic_caps = [
    // Core
    'read',

    // Posts
    'edit_posts',
    'edit_others_posts',
    'edit_published_posts',
    'publish_posts',
    'delete_posts',
    'delete_others_posts',      // ✅ REQUIRED (FIX)
    'delete_published_posts',

    // Media
    'upload_files',

    // Pages
    'edit_pages',
    'edit_others_pages',
    'edit_published_pages',
    'publish_pages',
    'delete_pages',
    'delete_others_pages',      // ✅ REQUIRED (FIX)
    'delete_published_pages',
];


    // Add any dynamic caps discovered from menus
    $dynamic = cmac_get_dynamic_menus();
    $menu_caps = [];
    foreach ($dynamic as $parent => $data) {
        $p_cap = $data['capability'] ?: cmac_get_menu_capability($parent);
        if ($p_cap) $menu_caps[$p_cap] = true;
        foreach ($data['submenus'] as $sm) {
            $s_cap = $sm['capability'] ?: cmac_get_menu_capability($sm['slug']);
            if ($s_cap) $menu_caps[$s_cap] = true;
        }
    }

    $all_caps = array_unique(array_merge($basic_caps, array_keys($menu_caps)));

    ?>

    <div class="wrap">
        <h1>Edit Role: <?php echo esc_html($role->name); ?> (<?php echo esc_html($role_key); ?>)</h1>

        <form method="POST">
            <?php wp_nonce_field('cmac_edit_role', '_cmac_edit_nonce'); ?>

            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row"><label for="role_name">Role Display Name</label></th>
                    <td><input name="role_name" type="text" id="role_name" value="<?php echo esc_attr($role->name); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row">Capabilities</th>
                    <td>
                        <p>Check capabilities to grant this role (Strict Mode: menus will only appear when role actually has the menu capability).</p>

                        <?php foreach ($all_caps as $cap): $checked = isset($role->capabilities[$cap]); ?>
                            <label style="display:block; margin-bottom:4px;">
                                <input type="checkbox" name="caps[<?php echo esc_attr($cap); ?>]" value="1" <?php checked($checked); ?> >
                                <?php echo esc_html($cap); ?>
                            </label>
                        <?php endforeach; ?>

                    </td>
                </tr>
                </tbody>
            </table>

            <p class="submit">
                <button class="button button-primary" name="cmac_save_caps">Save Capabilities</button>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=cmac-role-manager')); ?>">Back to roles</a>
            </p>
        </form>
    </div>

    <?php
}
