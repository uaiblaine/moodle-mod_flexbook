# BJ_deletion_reads_replica: The deletion gate reads the interaction, the activity and the learner's rows from the replica.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        [$item, $displayoptions, $completedlists] = self::read_from_primary(~;
    $to = q~        [$item, $displayoptions, $completedlists] = call_user_func(~;
}
s/\Q$from\E/$to/;
