<?php
if (!defined('ABSPATH')) exit;

/**
 * Item-Level Permissions admin UI (backend handlers)
 */

class CMAC_Item_Permissions_Admin {

    const ITEMS_PER_PAGE = 20;

    public static function init() {
        // Add submenu under existing top-level menu 'cmac-main' (match your main plugin)
        add_action('admin_menu', [__CLASS__, 'register_menu']);

        // Save via admin-post (non-AJAX form submit) — keep for backward compatibility
        add_action('admin_post_cmac_save_item_permissions', [__CLASS__, 'handle_post_save']);

        // AJAX endpoints
        add_action('wp_ajax_cmac_get_users_for_role', [__CLASS__, 'ajax_get_users_for_role']);
        add_action('wp_ajax_cmac_get_rule_json', [__CLASS__, 'ajax_get_rule_json']);
        add_action('wp_ajax_cmac_delete_rule', [__CLASS__, 'ajax_delete_rule']);
        add_action('wp_ajax_cmac_search_items', [__CLASS__, 'ajax_search_items']);

        // enqueue scripts/styles only on our plugin page
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
    }

    public static function register_menu() {
        // attach as submenu of your main plugin top-level menu (cmac-main) — keep same slug your plugin uses
        add_submenu_page(
            'cmac-main',               // parent slug (match your main plugin)
            'Item-Level Permissions',  // page title
            'Item-Level Permissions',  // menu title
            'manage_options',          // capability
            'cmac-item-permissions',   // menu slug
            [__CLASS__, 'render_screen'] // callback
        );
    }

    public static function enqueue_assets($hook) {
        if (strpos($hook, 'cmac-item-permissions') === false) return;

        wp_enqueue_script('jquery');
        // Inline minimal CSS to ensure alignment (no UI changes)
        wp_add_inline_style('wp-admin',
            '.cmac-row{display:flex;gap:12px;align-items:flex-start;margin-bottom:12px}'.
            '.cmac-items-panel{border:1px solid #ddd;padding:8px;max-height:260px;overflow:auto;background:#fff}'.
            '.cmac-users-container{border:1px solid #eee;padding:6px 15px;min-height:120px;background:#fff;min-width:200px;overflow:auto}'
        );
    }

    public static function render_screen() {
        if (!current_user_can('manage_options')) wp_die('Permission denied');

        $roles = wp_roles()->roles;
        $post_types = get_post_types(['public' => true], 'objects');

        // load saved rules
        $saved_rules = CMAC_Item_Permissions_Storage::get_rules();

        // Show screen
        ?>

        <div class="wrap">
            <h1>Item-Level Permissions</h1>

            <?php if (isset($_GET['saved'])): ?>
                <div class="updated"><p>Settings saved.</p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="cmac-item-form">
                <?php wp_nonce_field('cmac_item_permissions_nonce'); ?>
                <input type="hidden" name="action" value="cmac_save_item_permissions">
                <input type="hidden" id="cmac_edit_index" name="cmac_edit_index" value="-1">

                <div id="cmac-repeater-container">
                    <!-- Single default row (data-index=0). cloned rows will update data-index and names -->
                    <div class="cmac-row" data-index="0">
                        <select name="permissions[0][role]" class="cmac-role">
                            <?php foreach ($roles as $key => $r): ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php selected($key, 'administrator'); ?>><?php echo esc_html($r['name']); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Users container -->
                        <div class="cmac-users-container" data-idx="0">
                            <em>Select a role first.</em>
                        </div>

                        <select name="permissions[0][post_type]" class="cmac-pt">
                            <option value=""><?php esc_html_e('Select Post Type'); ?></option>
                            <?php foreach ($post_types as $pt => $obj): ?>
                                <option value="<?php echo esc_attr($pt); ?>"><?php echo esc_html($obj->label); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <div style="flex:1;">
                            <input type="text" class="cmac-items-search" placeholder="<?php esc_attr_e('Search items...'); ?>">
                            <button type="button" class="button cmac-search-btn">Search</button>
                            <span class="cmac-pagination-info"></span>
                            <div class="cmac-items-panel"></div>
                            <input type="hidden" name="permissions[0][items]" class="cmac-items-hidden" value="">
                        </div>
                    </div>
                </div>

                <p>
                    <!-- <button type="button" id="cmac-add-row" class="button">Add Rule</button> -->
                    <button type="submit" id="cmac-save-btn" class="button button-primary">Save Permissions</button>
                </p>
            </form>

            <h2>Saved Rules</h2>
            <table class="widefat">
                <thead><tr><th>Role</th><th>Users</th><th>Post Type</th><th>Allowed Items</th><th>Actions</th></tr></thead>
                <tbody id="cmac-saved-body">
                <?php if (empty($saved_rules)): ?>
                    <tr><td colspan="5">No rules saved.</td></tr>
                <?php else: ?>
                    <?php foreach ($saved_rules as $idx => $rule):
                        $users_arr = is_array($rule['users']) ? $rule['users'] : [];
                        $items_arr = is_array($rule['items']) ? $rule['items'] : [];
                    ?>
                        <tr data-idx="<?php echo esc_attr($idx); ?>">
                            <td><?php echo esc_html($rule['role']); ?></td>

                            <td>
                                <?php
                                if (!empty($users_arr)) {
                                    $names = [];
                                    foreach ($users_arr as $uid) {
                                        $u = get_user_by('id', intval($uid));
                                        if ($u) $names[] = esc_html($u->display_name);
                                    }
                                    echo implode('<br>', $names);
                                } else {
                                    echo 'No users';
                                }
                                ?>
                            </td>

                            <td><?php echo esc_html($rule['post_type']); ?></td>

                            <td>
                                <?php
                                if (!empty($items_arr)) {
                                    $lines = [];
                                    foreach ($items_arr as $pid) {
                                        $p = get_post(intval($pid));
                                        if ($p) $lines[] = esc_html(get_the_title($p->ID));
                                    }
                                    echo implode('<br>', $lines);
                                } else {
                                    echo 'No items';
                                }
                                ?>
                            </td>

                            <td>
                                <button class="button cmac-edit-saved" data-idx="<?php echo esc_attr($idx); ?>">Edit</button>
                                <button class="button cmac-remove-saved" data-idx="<?php echo esc_attr($idx); ?>">Remove</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

        </div>

        <script>
        (function($){
            var ajaxurl = '<?php echo admin_url('admin-ajax.php'); ?>';
            var itemsPerPage = <?php echo (int)self::ITEMS_PER_PAGE; ?>;

            // Load users for role into the given row (returns via callback when done)
            function loadUsers($row, role, callback) {
                var idx = parseInt($row.attr('data-index') || $row.find('.cmac-users-container').data('idx') || 0, 10);
                $.post(ajaxurl, { action: 'cmac_get_users_for_role', role: role, idx: idx }, function(json){
                    // server returns JSON { success: true, html: '...' }
                    if (typeof json === 'string') {
                        try { json = JSON.parse(json); } catch(e) { json = { success:false, html: '' }; }
                    }
                    if (json && json.success) {
                        // replace container in this row only
                        var $container = $row.find('.cmac-users-container').first();
                        $container.attr('data-idx', idx).html(json.html);
                        if (callback) callback();
                    } else {
                        $row.find('.cmac-users-container').html('<em>No users</em>');
                        if (callback) callback();
                    }
                }, 'json');
            }

            // Search items and render checkbox list
            function loadItemsPanel($row, page, q) {
                var pt = $row.find('.cmac-pt').val();
                if (!pt) {
                    $row.find('.cmac-items-panel').html('<em>Select a post type first.</em>');
                    return;
                }
                $row.find('.cmac-items-panel').html('Loading…');
                $.post(ajaxurl, { action: 'cmac_search_items', pt: pt, page: page, per_page: itemsPerPage, s: q||'' }, function(json){
                    var data = (typeof json === 'string') ? JSON.parse(json) : json;
                    var hidden = ($row.find('.cmac-items-hidden').val() || '').split(',').filter(Boolean).map(Number);
                    var html = '';
                    data.items.forEach(function(it){
                        var checked = (hidden.indexOf(it.id) !== -1) ? 'checked' : '';
                        html += '<label style="display:block"><input type="checkbox" value="'+it.id+'" '+checked+'> '+escapeHtml(it.title)+'</label>';
                    });
                    $row.find('.cmac-items-panel').html(html);
                    // pagination controls
                    var totalPages = Math.max(1, Math.ceil(data.total / itemsPerPage));
                    var pager = '<div style="margin-top:6px;">';
                    pager += '<button type="button" class="button cmac-page" data-page="1">Prev</button> ';
                    for (var p=1;p<=totalPages;p++) pager += '<button type="button" class="button cmac-page" data-page="'+p+'">'+p+'</button> ';
                    pager += '<button type="button" class="button cmac-page" data-page="'+totalPages+'">Next</button></div>';
                    $row.find('.cmac-pagination-info').html('Page '+page+' of '+totalPages).append(pager);
                }, 'json');
            }

            function escapeHtml(s){ return String(s).replace(/[&<>"'`=\/]/g, function(ch){ return '&#'+ch.charCodeAt(0)+';'; }); }

            // initial load for the single form row
            var $first = $('#cmac-repeater-container .cmac-row:first');
            loadUsers($first, $first.find('.cmac-role').val());

            // events
            $(document).on('change', '.cmac-role', function(){ loadUsers($(this).closest('.cmac-row'), $(this).val()); });

            $(document).on('change', '.cmac-pt', function(){ var $r = $(this).closest('.cmac-row'); $r.find('.cmac-items-hidden').val(''); loadItemsPanel($r,1,''); });
            $(document).on('click', '.cmac-search-btn', function(){ var $r = $(this).closest('.cmac-row'); loadItemsPanel($r,1,$r.find('.cmac-items-search').val()); });

            // add row (clones first row and renumbers inputs + data-index)
            /**$('#cmac-add-row').on('click', function(){
                var idx = $('#cmac-repeater-container .cmac-row').length;
                var $clone = $('#cmac-repeater-container .cmac-row:first').clone(false);
                // set data-index
                $clone.attr('data-index', idx);
                // rename form field names inside clone
                $clone.find('select, input[type="hidden"], input[type="text"]').each(function(){
                    var name = $(this).attr('name');
                    if (name) {
                        // replace the first numeric bracket group with new index
                        name = name.replace(/\[\d+\]/, '['+idx+']');
                        $(this).attr('name', name);
                    }
                    $(this).val('');
                });
                // update users container data-idx and clear content
                $clone.find('.cmac-users-container').attr('data-idx', idx).html('<em>Select a role first.</em>');
                $clone.find('.cmac-items-hidden').val('');
                $clone.find('.cmac-items-panel').html('<em>Select a post type first.</em>');
                $('#cmac-repeater-container').append($clone);
            });**/

            // handle checkbox toggle in items panel -> update hidden value
            $(document).on('change', '.cmac-items-panel input[type="checkbox"]', function(){
                var $r = $(this).closest('.cmac-row');
                var selected = [];
                $r.find('.cmac-items-panel input[type="checkbox"]:checked').each(function(){ selected.push($(this).val()); });
                $r.find('.cmac-items-hidden').val(selected.join(','));
            });

            // Edit saved rule: load data into first form row and set edit index
            $(document).on('click', '.cmac-edit-saved', function(){
                var idx = $(this).data('idx');
                $.post(ajaxurl, { action: 'cmac_get_rule_json', idx: idx }, function(json){
                    var row = $('#cmac-repeater-container .cmac-row:first');
                    // populate fields
                    row.find('.cmac-role').val(json.role).trigger('change');

                    // after users loaded for role -> check saved user boxes
                    loadUsers(row, json.role, function(){
                        if (Array.isArray(json.users) && json.users.length) {
                            // check boxes
                            json.users.forEach(function(uid){
                                row.find('.cmac-users-container input[type="checkbox"][value="'+uid+'"]').prop('checked', true);
                            });
                        }
                    });

                    row.find('.cmac-pt').val(json.post_type).trigger('change');
                    row.find('.cmac-items-hidden').val((json.items||[]).join(','));
                    loadItemsPanel(row, 1, '');
                    $('#cmac_edit_index').val(idx);
                    // scroll to form
                    $('html,body').animate({scrollTop: row.offset().top - 80}, 300);
                }, 'json');
            });

            // Remove saved rule
            $(document).on('click', '.cmac-remove-saved', function(){
                if (!confirm('Remove this rule?')) return;
                var idx = $(this).data('idx');
                $.post(ajaxurl, { action: 'cmac_delete_rule', idx: idx, _wpnonce: '<?php echo wp_create_nonce('cmac_item_permissions_nonce'); ?>' }, function(resp){
                    location.reload();
                });
            });

            // Pagination links in items panel
            $(document).on('click', '.cmac-page', function(){
                var page = $(this).data('page') || 1;
                var $r = $(this).closest('.cmac-row');
                loadItemsPanel($r, page, $r.find('.cmac-items-search').val());
            });

        })(jQuery);
        </script>

        <?php
    }

    /* ---------------- POST save handler (admin-post) ---------------- */
    public static function handle_post_save() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        if (empty($_POST['_wpnonce']) || !wp_verify_nonce(wp_unslash($_POST['_wpnonce']), 'cmac_item_permissions_nonce')) {
            wp_die('Security check failed');
        }

        $raw = $_POST['permissions'] ?? [];
        $edit_index = isset($_POST['cmac_edit_index']) ? intval($_POST['cmac_edit_index']) : -1;

        $incoming_rules = [];

        foreach ($raw as $row) {
            $role = sanitize_text_field($row['role'] ?? '');
            $pt = sanitize_text_field($row['post_type'] ?? '');
            $items_raw = $row['items'] ?? '';
            $users_raw = $row['users'] ?? [];
            if (!$role || !$pt) continue;
            // normalize items
            $items = [];
            if (is_array($items_raw)) $items = array_map('intval', $items_raw);
            else $items = array_filter(array_map('intval', explode(',', $items_raw)));
            $users = is_array($users_raw) ? array_map('intval', $users_raw) : [];
            $incoming_rules[] = ['role'=>$role, 'users'=>$users, 'post_type'=>$pt, 'items'=>array_values($items)];
        }

        $existing = CMAC_Item_Permissions_Storage::get_rules();

        if ($edit_index >= 0 && isset($existing[$edit_index])) {
            // update only the specified index
            CMAC_Item_Permissions_Storage::update_rule($edit_index, $incoming_rules[0] ?? $existing[$edit_index]);
        } else {
            // append all incoming rules to existing rules (append behavior)
            // If incoming_rules is empty, nothing to do
            if (!empty($incoming_rules)) {
                foreach ($incoming_rules as $r) {
                    CMAC_Item_Permissions_Storage::add_rule($r);
                }
            }
        }

        // After save redirect back to page (UI JS will reset form)
        wp_safe_redirect(add_query_arg('saved', '1', admin_url('admin.php?page=cmac-item-permissions')));
        exit;
    }

    /* ---------------- AJAX get users for role (returns checkbox HTML for given row index) ---------------- */
    public static function ajax_get_users_for_role() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        $role = sanitize_text_field($_POST['role'] ?? '');
        $idx = isset($_POST['idx']) ? intval($_POST['idx']) : 0;

        if (!$role) {
            echo json_encode(['success'=>true,'html'=>'<em>No users</em>']);exit;
        }

        $users = get_users(['role' => $role]);

        $html = '';
        if (!empty($users)) {
            foreach ($users as $u) {
                // name attribute must match row index: permissions[IDX][users][]
                $name = 'permissions[' . $idx . '][users][]';
                $html .= '<label style="display:block;margin:2px 0;">'
                      . '<input type="checkbox" name="'.esc_attr($name).'" value="'.esc_attr($u->ID).'"> '
                      . esc_html($u->display_name)
                      . '</label>';
            }
        } else {
            $html = '<em>No users</em>';
        }

        echo json_encode(['success'=>true,'html'=>$html]);exit;
    }

    /* ---------------- AJAX get rule JSON (for edit) ---------------- */
    public static function ajax_get_rule_json() {
        if (!current_user_can('manage_options')) wp_die();
        $idx = intval($_POST['idx'] ?? -1);
        $rule = CMAC_Item_Permissions_Storage::get_rule($idx);
        if (!$rule) echo json_encode(null);
        else echo json_encode($rule);
        exit;
    }

    /* ---------------- AJAX delete rule ---------------- */
    public static function ajax_delete_rule() {
        if (!current_user_can('manage_options')) wp_die();
        if (empty($_POST['_wpnonce']) || !wp_verify_nonce(wp_unslash($_POST['_wpnonce']), 'cmac_item_permissions_nonce')) wp_die('Security check failed');
        $idx = intval($_POST['idx'] ?? -1);
        CMAC_Item_Permissions_Storage::remove_rule($idx);
        echo '1';
        exit;
    }

    /* ---------------- AJAX search items (returns JSON) ---------------- */
    public static function ajax_search_items() {
        if (!current_user_can('manage_options')) wp_die();
        $pt = sanitize_text_field($_POST['pt'] ?? '');
        $page = max(1, intval($_POST['page'] ?? 1));
        $per = max(1, intval($_POST['per_page'] ?? self::ITEMS_PER_PAGE));
        $s = sanitize_text_field($_POST['s'] ?? '');

        if (!$pt) {
            echo json_encode(['items'=>[], 'total'=>0]);
            exit;
        }

        $args = [
            'post_type' => $pt,
            'post_status' => 'publish',
            's' => $s,
            'posts_per_page' => $per,
            'paged' => $page,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
        ];

        $q = new WP_Query($args);
        $ids = $q->posts;
        $total = $q->found_posts;

        $items = [];
        foreach ($ids as $id) $items[] = ['id' => (int)$id, 'title' => get_the_title($id)];

        echo json_encode(['items'=>$items, 'total'=> (int)$total ]);
        exit;
    }
}

CMAC_Item_Permissions_Admin::init();
