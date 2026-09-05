<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_flexbook\local;

/**
 * Helpers for installed Flexbook content type plugins.
 *
 * @package    mod_flexbook
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class installed_contenttypes {
    /**
     * Return metadata for all installed Flexbook-compatible content type plugins.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_all(): array {
        $enabledraw = get_config('mod_flexbook', 'enablecontenttypes');
        $enabledlist = $enabledraw !== false && $enabledraw !== '' ? explode(',', $enabledraw) : [];
        $hasenabledconfig = $enabledraw !== false && $enabledraw !== '';

        $seen = [];
        $types = [];

        foreach (array_keys(\core_component::get_plugin_list('ivplugin')) as $subplugin) {
            $component = 'ivplugin_' . $subplugin;
            if (isset($seen[$component])) {
                continue;
            }
            $seen[$component] = true;
            $row = self::build_row($component, false, $enabledlist, $hasenabledconfig);
            if ($row !== null) {
                $types[] = $row;
            }
        }

        $callbacks = ['ivplugin', 'fbplugin'];
        foreach ($callbacks as $callback) {
            $customs = get_plugins_with_function($callback);
            foreach ($customs as $custom) {
                foreach ($custom as $function) {
                    $component = str_replace('_' . $callback, '', $function);
                    if (isset($seen[$component])) {
                        continue;
                    }
                    $seen[$component] = true;
                    $row = self::build_row($component, true, $enabledlist, $hasenabledconfig);
                    if ($row !== null) {
                        $types[] = $row;
                    }
                }
            }
        }

        usort($types, static function (array $a, array $b): int {
            return strcasecmp($a['title'], $b['title']);
        });

        return $types;
    }

    /**
     * The content types enabled on this site, as component names.
     *
     * The one place `mod_flexbook/enablecontenttypes` should be read from. Seven callers used to
     * read and explode it themselves and only settings.php fell back to the installed list, so an
     * unset setting meant "everything" on the settings page and "nothing" everywhere else -- a
     * contradiction rather than an oversight. A fresh install has the value written by
     * admin_apply_default_settings(); a site older than the setting does not, and there every
     * interaction failed to resolve a handler and embed.php threw invalidinteractiontype.
     *
     * Note this makes an empty setting mean "all installed types", so switching every content type
     * off is not expressible. That was already true of the settings page, which is where an admin
     * would look to check; the alternative reading would have left that page lying.
     *
     * @return string[] Component names, e.g. ['ivplugin_richtext', 'local_ivquiz'].
     */
    public static function get_enabled(): array {
        $raw = get_config('mod_flexbook', 'enablecontenttypes');
        if ($raw === false || $raw === '') {
            $raw = self::get_default_enabled();
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $raw))));
    }

    /**
     * Comma-separated list of all installed components (default when setting is empty).
     *
     * @return string
     */
    public static function get_default_enabled(): string {
        $components = array_column(self::get_all(), 'component');
        return implode(',', $components);
    }

    /**
     * Whether a plugin supports Flexbook interactions.
     *
     * @param string $component
     * @return bool
     */
    private static function supports_flexbook(string $component): bool {
        $class = $component . '\\main';
        if (!class_exists($class)) {
            return false;
        }

        try {
            $instance = new $class();
            if (!method_exists($instance, 'get_property')) {
                return false;
            }
            $props = $instance->get_property();
            return isset($props['flexbook']) && $props['flexbook'] === true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Build a single installed plugin row.
     *
     * @param string $component Plugin component name.
     * @param bool $external True for local content type plugins.
     * @param array $enabledlist Enabled component names from site config.
     * @param bool $hasenabledconfig Whether enablecontenttypes has been configured.
     * @return array|null Installed row data, or null when unsupported by Flexbook.
     */
    private static function build_row(
        string $component,
        bool $external,
        array $enabledlist,
        bool $hasenabledconfig
    ): ?array {
        if (!self::supports_flexbook($component)) {
            return null;
        }

        $versionconfig = get_config($component);
        $version = !empty($versionconfig->version) ? (string) $versionconfig->version : '';

        $title = get_string('pluginname', $component);
        $icon = 'bi bi-cursor';
        $description = '';
        $props = null;

        $class = $component . '\\main';
        try {
            $instance = new $class();
            if (method_exists($instance, 'get_property')) {
                $props = $instance->get_property();
                if (!empty($props['title'])) {
                    $title = $props['title'];
                }
                if (!empty($props['icon'])) {
                    $icon = $props['icon'];
                }
                if (!empty($props['description'])) {
                    $description = $props['description'];
                }
            }
        } catch (\Throwable $e) {
            debugging(
                'Failed to load content type properties for ' . $component . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER,
            );
        }

        $enabled = !$hasenabledconfig || in_array($component, $enabledlist, true);
        $activation = self::resolve_activation_fields($component);

        return [
            'component' => $component,
            'title' => $title,
            'icon' => $icon,
            'description' => $description,
            'version' => $version,
            'external' => $external,
            'enabled' => $enabled,
            'paid' => $activation['paid'],
            'activated' => $activation['activated'],
        ];
    }

    /**
     * Resolve paid flag and activation status for an installed plugin row.
     *
     * @param string $component Plugin component name.
     * @return array Array with paid and activated boolean flags.
     */
    private static function resolve_activation_fields(string $component): array {
        /* The local paid lookup, never the remote catalog. This runs once per installed content type
           while the admin settings tree is built, on every admin page; the catalog lookup fetched
           GitHub on a cold cache, so a server without internet access paid one connect timeout per
           row: measured at fourteen attempts and 140 seconds for one admin page. */
        if (!\mod_interactivevideo\local\contenttype_activation::is_paid($component)) {
            return ['paid' => false, 'activated' => false];
        }

        $status = \mod_interactivevideo\local\contenttype_activation::ensure_activation($component, false);

        return [
            'paid' => true,
            // Strict: whether the license server's answer is currently held. This is what the
            // badge reports.
            'activated' => !empty($status['active']),
        ];
    }
}
