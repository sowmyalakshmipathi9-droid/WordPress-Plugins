<?php
/*
Plugin Name: Custom User Access Control
Description: Plugin to manage menu visibility, user roles, and item-level (post/page) permissions
Version: 1.0
Author: Sowmya Lakshmipathi
*/

if (!defined('ABSPATH')) exit;

// Define plugin paths
define('CMAC_DIR', plugin_dir_path(__FILE__));
define('CMAC_INC', CMAC_DIR . 'includes/');

// Include separated modules
require_once CMAC_INC . 'helpers.php';
require_once CMAC_INC . 'role-manager.php';
require_once CMAC_INC . 'menu-access-control.php';
require_once CMAC_INC . 'item-permissions-storage.php';
require_once CMAC_INC . 'item-permissions-admin.php';
require_once CMAC_INC . 'item-permissions-engine.php';

add_action('admin_enqueue_scripts', function () {
    wp_enqueue_script(
        'cmac-script',
        plugin_dir_url(__FILE__) . 'script.js',
        ['jquery'],
        filemtime(plugin_dir_path(__FILE__) . 'script.js'),
        true
    );

    wp_localize_script('cmac-script', 'cmacItemPerms', [
        'ajax'  => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('cmac_item_permissions_nonce'),
    ]);

    wp_enqueue_style(
        'cmac-style',
        plugin_dir_url(__FILE__) . 'style.css',
        [],
        filemtime(plugin_dir_path(__FILE__) . 'style.css')
    );
});
