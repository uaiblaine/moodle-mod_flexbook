# SGR_group_rule_not_delegated: the separate-groups rule no longer asks the host's definition and lets everyone through.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return \mod_interactivevideo\local\group_visibility::user_visible($context, $userid);~;
    $to = q~        return true;~;
}
s/\Q$from\E/$to/;
