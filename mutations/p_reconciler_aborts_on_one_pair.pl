# P_reconciler_aborts_on_one_pair: One failing pair aborts the whole reconciler run.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~self::note_failure($summary, $sweep->report, $cmid, $userid, $e, false);
                    continue;~;
    $to = q~self::note_failure($summary, $sweep->report, $cmid, $userid, $e, false);
                    throw $e;~;
}
s/\Q$from\E/$to/;
