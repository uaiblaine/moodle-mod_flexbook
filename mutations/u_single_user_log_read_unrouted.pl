# U_single_user_log_read_unrouted: A single-user log read goes to the replica again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (count($userids) === 1) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
