# M_settings_absence_cached: A course without settings is cached as such, hiding a row restored later.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $settings = $cache->get($courseid);
        if (!$settings) {
            $settings = self::read_from_primary(
                function () use ($DB, $courseid) {
                    return $DB->get_record('flexbook_settings', ['courseid' => $courseid]);
                },
                'flexbook_settings'
            );
            if ($settings) {
                $cache->set($courseid, $settings);
            }
        }~;
    $to = q~        $settings = $cache->get($courseid);
        if ($settings === false) {
            $settings = self::read_from_primary(
                function () use ($DB, $courseid) {
                    return $DB->get_record('flexbook_settings', ['courseid' => $courseid]);
                },
                'flexbook_settings'
            );
            $cache->set($courseid, $settings ?: []);
        }~;
}
s/\Q$from\E/$to/;
