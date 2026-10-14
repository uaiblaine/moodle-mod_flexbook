# SGH_graded_item_unchecked: record_graded_completion takes any interaction id, another activity's included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $completioninputs = self::require_gradable_item($cmid, $toggledid);
        $type = $completioninputs['types'][$toggledid];~;
    $to = q~        $completioninputs = self::get_completion_inputs($cmid);
        $type = $completioninputs['types'][$toggledid] ?? 'testgraded';~;
}
s/\Q$from\E/$to/;
