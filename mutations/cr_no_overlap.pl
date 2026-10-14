# CR_no_overlap: The period starts exactly at the last run.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return $lastrun > 0 ? max(0, $lastrun - self::WATERMARK_OVERLAP) : 0;~;
    $to = q~return $lastrun;~;
}
s/\Q$from\E/$to/;
