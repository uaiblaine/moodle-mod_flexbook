# EB_install_declares_no_pair_index: install.xml forgets the (cmid, userid) index.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                <INDEX NAME="cmiduserid" UNIQUE="false" FIELDS="cmid, userid" COMMENT="Hot lookup: one learner's progress in one activity, and the reconciler's probe"/>
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
