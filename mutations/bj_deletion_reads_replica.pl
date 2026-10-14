# BJ_deletion_reads_replica: The deletion gate reads the interaction and the activity from the replica.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        [$item, $displayoptions] = self::read_from_primary(~;
    $to = q~        [$item, $displayoptions] = call_user_func(~;
}
s/\Q$from\E/$to/;
