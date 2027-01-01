# CUA_clear_keeps_percentage: A clear leaves the stored completion percentage as it was.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $completion->completionpercentage = self::calculate_completion_percentage(
                $remaining,
                $inputs['items'],
                $completion->completionpercentage,
                $inputs['reachable']
            );
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
