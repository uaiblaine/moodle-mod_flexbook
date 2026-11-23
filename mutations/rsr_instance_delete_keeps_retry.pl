# RSR_instance_delete_keeps_retry: Deleting an activity leaves its retry entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    \mod_flexbook\local\reconciler_state::forget_learners([(int) $cm->id]);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
