# BF_content_stored_read_unrouted: The stored content bank id is read from the replica.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $stored = \\mod_flexbook\\util::read_from_primary(~;
    $to = q~            $stored = call_user_func(~;
}
s/\Q$from\E/$to/;
