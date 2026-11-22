# OLC_commit_writes_owned_log: a browser save writes and deletes the log row of a type that owns it.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~            !self::is_log_owned_type($storedtype),
            true
        );~;
    $to = q~            true,
            true
        );~;
}
s/\Q$from\E/$to/;
