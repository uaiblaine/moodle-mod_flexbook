# RSU_course_delete_keeps_retry: Deleting a course leaves its activities' retry entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\reconciler_state::forget_course((int) $hook->course->id);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
