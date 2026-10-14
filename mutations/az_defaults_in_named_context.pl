# AZ_defaults_in_named_context: Course defaults are authorised in whatever context the request names.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        self::require_in_context($coursecontext, $capability);~;
    $to = q~        self::require_in_context($context, $capability);~;
}
s/\Q$from\E/$to/;
