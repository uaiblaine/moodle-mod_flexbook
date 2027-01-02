# ST04_rule_skips_entry: require_staff asks the capability alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($coursecontext && !self::enters(get_course((int) $coursecontext->instanceid))) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
