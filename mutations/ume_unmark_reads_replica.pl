# UME_unmark_reads_replica: The un-mark rule reads the interaction and the learner's rows from the replica.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        [$tracking, $completedlists] = self::read_from_primary(~;
    $to = q~        [$tracking, $completedlists] = call_user_func(~;
}
s/\Q$from\E/$to/;
