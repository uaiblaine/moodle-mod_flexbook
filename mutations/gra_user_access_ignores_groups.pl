# GRA_user_access_ignores_groups: Another user's data is reached on the capability alone, whatever the groups.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::require_learner_in_visible_group($context, (int) $userid);~;
    $to = q~            $context = $context;~;
}
s/\Q$from\E/$to/;
