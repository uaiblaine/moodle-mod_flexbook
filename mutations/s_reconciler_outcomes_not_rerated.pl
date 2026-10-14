# S_reconciler_outcomes_not_rerated: Outcomes are rated from an empty row, not the merged one.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~decode_progress($record);~;
    $to = q~decode_progress((object) ['completeditems' => '[]', 'completiondetails' => '[]']);~;
}
s/\Q$from\E/$to/;
