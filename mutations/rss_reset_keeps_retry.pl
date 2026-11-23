# RSS_reset_keeps_retry: A completion reset leaves the course's retry entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            \mod_flexbook\local\reconciler_state::forget_learners(array_map('intval', $coursemoduleids));
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
