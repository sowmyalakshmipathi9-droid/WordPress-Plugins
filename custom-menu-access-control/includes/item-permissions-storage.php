<?php
if (!defined('ABSPATH')) exit;

/**
 * CMAC_Item_Permissions_Storage
 */
class CMAC_Item_Permissions_Storage {

    private static $option_key = 'cmac_item_permissions_rules';

    public static function get_rules() {
        $r = get_option(self::$option_key, []);
        if (!is_array($r)) return [];
        return $r;
    }

    public static function save_rules(array $rules) {
        update_option(self::$option_key, array_values($rules));
    }

    public static function add_rule(array $rule) {
        $rules = self::get_rules();
        $rules[] = $rule;
        self::save_rules($rules);
        return count($rules) - 1;
    }

    public static function update_rule($index, array $rule) {
        $rules = self::get_rules();
        if (!isset($rules[$index])) return false;
        $rules[$index] = $rule;
        self::save_rules($rules);
        return true;
    }

    public static function get_rule($index) {
        $rules = self::get_rules();
        return $rules[$index] ?? null;
    }

    public static function remove_rule($index) {
        $rules = self::get_rules();
        if (!isset($rules[$index])) return false;
        array_splice($rules, $index, 1);
        self::save_rules($rules);
        return true;
    }
}
