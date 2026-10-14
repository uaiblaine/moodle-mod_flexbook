# ED_probe_unbounded: The probe's window bounds lose their plain range conjunct.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~"timecreated >= :fromtlow AND timecreated <= :tothigh
~;
    $to = q~":fromtlow >= 0 AND :tothigh >= 0
~;
}
s/\Q$from\E/$to/;
