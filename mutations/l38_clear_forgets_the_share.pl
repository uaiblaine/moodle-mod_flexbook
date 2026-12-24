# L38_clear_forgets_the_share: the learner's own clear forgets the share of the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$new['overriddenPercent'] = self::share_of_worth($decoded);~;
    $to = q~$new['overriddenPercent'] = null;~;
}
s/\Q$from\E/$to/;
