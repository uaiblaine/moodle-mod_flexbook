# PLR_refused_deletion_untold: The player keeps the server's reason to itself when a deletion is refused.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~escapeHtml(error?.message || ~;
    $to = q~escapeHtml(~;
}
s/\Q$from\E/$to/;
