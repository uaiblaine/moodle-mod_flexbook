# PDB_future_time_kept: A posted completion time later than now is stored as posted.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            } else if ((float) $detail->timecompleted > $nowms) {
                $detail->timecompleted = $nowms;
            }~;
    $to = q~            }~;
}
s/\Q$from\E/$to/;
