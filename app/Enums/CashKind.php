<?php

namespace App\Enums;

enum CashKind: string
{
    case OpeningBalance = 'opening_balance';
    case PatrolDeposit = 'patrol_deposit';
    case DirectDeposit = 'direct_deposit';
    case Expense = 'expense';
    case LoanDisbursement = 'loan_disbursement';
    case LoanRepayment = 'loan_repayment';
    case Correction = 'correction';
}
