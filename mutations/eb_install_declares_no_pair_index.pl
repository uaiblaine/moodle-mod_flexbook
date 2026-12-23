# EB_install_declares_no_pair_index: install.xml forgets the (cmid, userid) index.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                <INDEX NAME="cmiduserid" UNIQUE="true" FIELDS="cmid, userid" COMMENT="One row per learner and activity, and the hot lookup of it"/>
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
