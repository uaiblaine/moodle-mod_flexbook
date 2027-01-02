# ST03_rule_skips_capability: require_staff lets in an enrolled reader without the capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $capabilities = (array) $capability;
        if (!has_any_capability($capabilities, $context)) {~;
    $to = q~        $capabilities = (array) $capability;
        if (false) {~;
}
s/\Q$from\E/$to/;
