# SKE_error_toast_markup: The server's message is markup in the toast.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~addToast(escapeHtml(resData.error)~;
    $to = q~addToast(resData.error~;
}
s/\Q$from\E/$to/;
