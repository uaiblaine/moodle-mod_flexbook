# CUI_merge_keeps_instant_after_clear: The merge keeps the completion instant of a row a clear took below the rule.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($removedbyclear && !util::meets_completion_rule($inputs, (int) $keep->completionpercentage, $items)) {
                $timecompleted = 0;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
