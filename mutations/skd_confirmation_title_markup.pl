# SKD_confirmation_title_markup: The interaction's title is markup in the confirmation and the toast.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~escapeHtml($this.closest('table').find('th').eq(cellIndex).text())~;
    $to = q~$this.closest('table').find('th').eq(cellIndex).text()~;
}
s/\Q$from\E/$to/;
