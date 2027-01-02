# GRB_delete_progress_ignores_groups: A deletion of progress reaches a learner of another group.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            util::require_learner_in_visible_group($context, (int) $completion->userid);~;
    $to = q~            $context = $context;~;
}
s/\Q$from\E/$to/;
