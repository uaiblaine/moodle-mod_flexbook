# CUC_clear_stamps_instant: A clear that leaves a row meeting the rule stamps a completion instant it had not.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!self::meets_completion_rule($inputs, (int) $completion->completionpercentage, $remaining)) {
                $completion->timecompleted = 0;
            }
~;
    $to = q~            $completion->timecompleted = self::meets_completion_rule($inputs, (int) $completion->completionpercentage, $remaining)
                ? ($completion->timecompleted ?: time())
                : 0;
~;
}
s/\Q$from\E/$to/;
