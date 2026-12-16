<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * CMAC Menu Access Control
 * Stable for WP 6.8+ / PHP 8.1+
 */

class CMAC_Menu_Access_Control {

private static function get_core_roles() {
    return [
        'administrator',
        'editor',
        'author',
        'contributor',
        'subscriber',
    ];
}

    const OPTION_KEY = 'cmac_menu_permissions';

    public static function init() {

        // UI
        add_action('admin_menu', [__CLASS__, 'register_submenu'], 20);

        // Save handler
        add_action('admin_init', [__CLASS__, 'save']);

        /**
         * Normalize menu AFTER all plugins add menus
         * (fixes URE / PublishPress numeric-key corruption)
         */
        add_action('admin_menu', function () {
            global $menu;
            if (is_array($menu)) {
                $menu = array_values($menu);
            }
        }, PHP_INT_MAX - 2);

        /**
         * Final enforcement — MUST be last
         */
        add_action('admin_menu', [__CLASS__, 'filter_menus'], PHP_INT_MAX);
    }

    /**
     * Register submenu page
     */
    public static function register_submenu() {
        add_submenu_page(
            'cmac-main',
            'Menu Access Control',
            'Menu Access Control',
            'manage_options',
            'cmac-menu-access',
            [__CLASS__, 'render_page']
        );
    }

    /**
     * Save permissions
     */
    public static function save() {

        if (
            empty($_POST['cmac_menu_nonce']) ||
            !wp_verify_nonce($_POST['cmac_menu_nonce'], 'cmac_menu_save')
        ) {
            return;
        }

        if (empty($_POST['role'])) {
            return;
        }

        $role = sanitize_text_field($_POST['role']);

        $allowed = [];
        if (!empty($_POST['allowed_items']) && is_array($_POST['allowed_items'])) {
            $allowed = array_values(
                array_unique(
                    array_map('sanitize_text_field', $_POST['allowed_items'])
                )
            );
        }

        $all = get_option(self::OPTION_KEY, []);
        if (!is_array($all)) {
            $all = [];
        }

        $all[$role] = $allowed;
        update_option(self::OPTION_KEY, $all);
    }

    /**
     * Render settings page
     */
    public static function render_page() {
        global $menu;

        $roles = wp_roles()->roles;
        $selected_role = isset($_GET['role'])
            ? sanitize_text_field($_GET['role'])
            : 'administrator';

        $permissions = get_option(self::OPTION_KEY, []);
       $has_saved_config =
    isset($permissions[$selected_role]) &&
    is_array($permissions[$selected_role]) &&
    !empty($permissions[$selected_role]);

        $saved = $has_saved_config ? $permissions[$selected_role] : [];


        ?>
        <div class="wrap">
            <h1>Menu Access Control</h1>

            <form method="get">
                <input type="hidden" name="page" value="cmac-menu-access">
                <label><strong>Select User Role:</strong></label>
                <select name="role" onchange="this.form.submit()">
                    <?php foreach ($roles as $key => $role): ?>
                        <option value="<?php echo esc_attr($key); ?>"
                            <?php selected($selected_role, $key); ?>>
                            <?php echo esc_html($key); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <hr>

            <form method="post">
                <?php wp_nonce_field('cmac_menu_save', 'cmac_menu_nonce'); ?>
                <input type="hidden" name="role" value="<?php echo esc_attr($selected_role); ?>">

                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>Parent Menu</th>
                            <th style="width:90px;">Allow</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (!empty($menu) && is_array($menu)) :
                            foreach ($menu as $item) :

                                // STRICT validation (fixes Undefined array key)
                                if (
                                    !is_array($item) ||
                                    !isset($item[0], $item[2]) ||
                                    $item[2] === ''
                                ) {
                                    continue;
                                }

                                // Ignore CMAC itself
                                if (in_array($item[2], ['cmac-main', 'cmac-menu-access'], true)) {
                                    continue;
                                }

                                // Ignore separators
                                if ($item[2] === 'separator1' || $item[2] === 'separator2') {
                                    continue;
                                }

                                $slug  = (string) $item[2];
                                $label = trim(wp_strip_all_tags((string) $item[0]));

                                if ($label === '') {
                                    continue;
                                }

                                $wp_roles = wp_roles();
                                $role_obj = $wp_roles->get_role($selected_role);
                                $core_roles = self::get_core_roles();

                                if ($has_saved_config) {
                                    // CMAC override always wins
                                    $checked = in_array($slug, $saved, true);

                                } elseif (in_array($selected_role, $core_roles, true)) {
                                    // Only default WP roles auto-map capabilities
                                    $capability = $item[1] ?? 'read';
                                    $checked = $role_obj && !empty($role_obj->capabilities[$capability]);

                                } else {
                                    // Custom roles start blank
                                    $checked = false;
                                }


                                ?>
                                <tr>
                                    <td><?php echo esc_html($label); ?></td>
                                    <td>
                                        <input type="checkbox"
                                               name="allowed_items[]"
                                               value="<?php echo esc_attr($slug); ?>"
                                               <?php checked($checked); ?>>
                                    </td>
                                </tr>
                            <?php
                            endforeach;
                        endif;
                        ?>
                    </tbody>
                </table>

                <p>
                    <button class="button button-primary">Save Changes</button>
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Enforce menu permissions
     */
    public static function filter_menus() {
        global $menu, $submenu;

        if (!is_array($menu)) {
            return;
        }

        $user  = wp_get_current_user();
        $roles = is_array($user->roles) ? array_values($user->roles) : [];

        // No role assigned → do nothing (prevents PHP warning)
        if (empty($roles)) {
            return;
        }

        // Administrators see everything
        if (in_array('administrator', $roles, true)) {
            return;
        }

        // Safely pick first role
        $role = $roles[0];


        $permissions = get_option(self::OPTION_KEY, []);
        $allowed = is_array($permissions[$role] ?? null)
            ? $permissions[$role]
            : [];
        // No explicit override → keep WordPress default menus
        if (empty($allowed)) {
            return;
        }

        /**
         * Filter parent menus
         */
        $filtered_menu = [];

        foreach ($menu as $item) {
            if (!is_array($item) || empty($item[2])) {
                continue;
            }

            if (in_array($item[2], $allowed, true)) {
                $filtered_menu[] = $item;
            }
        }

        $menu = array_values($filtered_menu);

        /**
         * Filter submenus
         */
        if (!is_array($submenu)) {
            return;
        }

        foreach ($submenu as $parent => $items) {

            // Remove submenu if parent no longer exists
            $parent_exists = false;
            foreach ($menu as $m) {
                if (($m[2] ?? '') === $parent) {
                    $parent_exists = true;
                    break;
                }
            }

            if (!$parent_exists) {
                unset($submenu[$parent]);
                continue;
            }

            foreach ($items as $i => $sub) {
                if (!isset($sub[2])) {
                    unset($submenu[$parent][$i]);
                    continue;
                }

                /**
                 * If parent is allowed, KEEP submenus
                 * (WordPress core behavior)
                 */
                if (in_array($parent, $allowed, true)) {
                    continue;
                }

                /**
                 * Otherwise, enforce strict submenu check
                 */
                if (!in_array($sub[2], $allowed, true)) {
                    unset($submenu[$parent][$i]);
                }
            }


            $submenu[$parent] = array_values($submenu[$parent]);
        }
    }
}

CMAC_Menu_Access_Control::init();
