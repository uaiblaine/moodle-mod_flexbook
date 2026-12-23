# CL4_configuration_hook_unregistered: core's course deletion no longer reaches the helper.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    [
        'hook' => \core_course\hook\before_course_deleted::class,
        'callback' => \mod_flexbook\hook_callbacks::class . '::delete_course_configuration',
        'priority' => 0,
    ],
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
