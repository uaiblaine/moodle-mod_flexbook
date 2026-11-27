# CL4_configuration_hook_unregistered: core's course deletion no longer reaches the helper.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'::delete_course_configuration'~;
    $to = q~'::forget_deleted_course'~;
}
s/\Q$from\E/$to/;
