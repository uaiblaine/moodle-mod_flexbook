# CUD_clear_writes_old_columns: A clear computes the percentage and the instant and writes neither.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::write_owned_completion_fields($completion, [
                'completeditems',
                'completiondetails',
                'xp',
                'completionpercentage',
                'timecompleted',
            ]);~;
    $to = q~            self::write_owned_completion_fields($completion, ['completeditems', 'completiondetails', 'xp']);~;
}
s/\Q$from\E/$to/;
