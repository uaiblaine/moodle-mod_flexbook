# RSV_forget_user_reaches_named_rows: Forgetting learner 0 deletes the cursor and the watermarks.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'userid = :userid AND userid > 0'~;
    $to = q~'userid = :userid'~;
}
s/\Q$from\E/$to/;
