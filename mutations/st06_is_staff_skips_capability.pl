# ST06_is_staff_skips_capability: is_staff answers yes to an enrolled reader without the capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!has_any_capability((array) $capability, $context)) {
            return false;
        }~;
    $to = q~~;
}
s/\Q$from\E/$to/;
