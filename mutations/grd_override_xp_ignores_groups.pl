# GRD_override_xp_ignores_groups: An XP override reaches a learner of another group.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        util::require_learner_in_visible_group($context, (int) $record->userid);

        $result = util::override_completion_xp(~;
    $to = q~
        $result = util::override_completion_xp(~;
}
s/\Q$from\E/$to/;
