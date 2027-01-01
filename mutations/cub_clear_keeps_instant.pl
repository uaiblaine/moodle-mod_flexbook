# CUB_clear_keeps_instant: A clear that takes the learner below the rule keeps the completion instant.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!self::meets_completion_rule($inputs, (int) $completion->completionpercentage, $remaining)) {
                $completion->timecompleted = 0;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
