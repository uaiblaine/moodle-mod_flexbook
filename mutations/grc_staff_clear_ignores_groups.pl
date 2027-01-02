# GRC_staff_clear_ignores_groups: A staff clear reaches a learner of another group.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        util::require_learner_in_visible_group($context, (int) $record->userid);
        // An interaction deleted since~;
    $to = q~        // An interaction deleted since~;
}
s/\Q$from\E/$to/;
