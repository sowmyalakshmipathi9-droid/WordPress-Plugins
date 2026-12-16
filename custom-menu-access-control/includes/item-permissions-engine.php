<?php
if (!defined('ABSPATH')) exit;

/**
 * CMAC_Item_Permissions_Engine
 *
 * Enforces item-level rules in the admin area:
 *  - restricts the post listing (edit.php) to allowed items (if rule for the user's role contains specific items)
 *  - removes edit/delete capability for posts not in allowed list
 */

class CMAC_Item_Permissions_Engine {

    public static function init() {
        add_action('pre_get_posts', [__CLASS__, 'maybe_restrict_admin_list'], 1);
        add_filter('user_has_cap', [__CLASS__, 'filter_user_caps'], 10, 4);
    }

    /**
     * Restrict admin listing (edit.php) to allowed item IDs when a rule exists for this user's role and post type.
     */
    public static function maybe_restrict_admin_list($query) {
        if (!is_admin() || !$query->is_main_query()) return;

        global $pagenow;
        if ($pagenow !== 'edit.php') return;

        $post_type = $query->get('post_type') ?: 'post';

        $user = wp_get_current_user();
        if (empty($user->ID)) return;

        $all_rules = CMAC_Item_Permissions_Storage::get_rules();

        // build allowed IDs for the current user's roles for this post type
        $allowed_ids = null; // null = no restriction
        foreach ($all_rules as $rule) {
            if (!in_array($rule['role'], (array)$user->roles, true)) continue;
            if ($rule['post_type'] !== $post_type) continue;
            if (empty($rule['items'])) {
                $allowed_ids = null;
                break;
            }
            if (!empty($rule['users']) && !in_array($user->ID, $rule['users'], true)) {
                continue;
            }
            if ($allowed_ids === null) $allowed_ids = [];
            $allowed_ids = array_unique(array_merge($allowed_ids, (array)$rule['items']));
        }

        if (is_array($allowed_ids)) {
            if (empty($allowed_ids)) {
                $query->set('post__in', [0]);
            } else {
                $query->set('post__in', $allowed_ids);
            }
        }
    }

    /**
     * Filter user capabilities: remove edit_post/delete_post capability for posts not in allowed list.
     */
    public static function filter_user_caps($allcaps, $caps, $args, $user) {
        if (empty($args)) return $allcaps;

        $meta_cap = $args[0];

        if (!in_array($meta_cap, ['edit_post', 'delete_post', 'read_post'], true)) {
            return $allcaps;
        }

        $post_id = isset($args[2]) ? intval($args[2]) : 0;
        if (!$post_id) return $allcaps;

        $post = get_post($post_id);
        if (!$post) return $allcaps;
        $post_type = $post->post_type;

        $rules = CMAC_Item_Permissions_Storage::get_rules();

        $user_roles = (array)$user->roles;
        $is_allowed = null; // null == no rule hit (allow by default)
        foreach ($rules as $rule) {
            if (!in_array($rule['role'], $user_roles, true)) continue;
            if ($rule['post_type'] !== $post_type) continue;

            if (empty($rule['items'])) {
                $is_allowed = true;
                break;
            }

            if (!empty($rule['users']) && !in_array($user->ID, $rule['users'], true)) {
                continue;
            }

            if (in_array($post_id, $rule['items'], true)) {
                $is_allowed = true;
                break;
            }

            $is_allowed = false;
        }

        if ($is_allowed === false) {
            if (isset($allcaps['edit_posts'])) $allcaps['edit_posts'] = false;
            if (isset($allcaps['delete_posts'])) $allcaps['delete_posts'] = false;
            $allcaps['cmac_denied_post_'.$post_id] = false;
        }

        return $allcaps;
    }
}

CMAC_Item_Permissions_Engine::init();
