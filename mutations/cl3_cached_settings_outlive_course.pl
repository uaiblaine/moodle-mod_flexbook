# CL3_cached_settings_outlive_course: deleting a course leaves its settings in the shared cache.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \cache::make('mod_flexbook', 'fb_settings')->delete($courseid);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
