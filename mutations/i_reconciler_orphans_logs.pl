# I_reconciler_orphans_logs: The logs of a removed row keep pointing at it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $DB->set_field('flexbook_log', 'completionid', $keep->id, ['completionid' => $extra->id]);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
