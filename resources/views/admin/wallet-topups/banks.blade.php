@extends('admin.layouts.app')

@section('title', 'Bank Accounts')

@section('content')

<style>
    .bank-page {
        max-width: 1250px;
        margin: auto;
        padding: 24px;
        color: #10254b;
    }

    .bank-header {
        margin-bottom: 24px;
    }

    .bank-header h1 {
        font-size: 26px;
        font-weight: 800;
        margin: 0 0 8px;
    }

    .bank-header p {
        color: #64748b;
        font-size: 14px;
        line-height: 1.6;
    }

    .bank-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 24px;
        margin-bottom: 20px;
        box-shadow: 0 3px 12px rgba(15, 23, 42, .03);
    }

    .bank-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 22px;
    }

    .bank-card-header h2 {
        font-size: 18px;
        font-weight: 700;
        margin: 0;
    }

    .bank-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    .bank-field {
        min-width: 0;
    }

    .bank-field label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .bank-field input,
    .bank-field select {
        width: 100%;
        box-sizing: border-box;
        padding: 12px 14px;
        border: 1px solid #dbe2ea;
        border-radius: 9px;
        background: #fff;
        color: #10254b;
        font-size: 14px;
        min-height: 44px;
        outline: none;
    }

    .bank-field input:focus,
    .bank-field select:focus {
        border-color: #10254b;
        box-shadow: 0 0 0 3px rgba(16, 37, 75, .08);
    }

    .bank-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 24px;
        padding-top: 20px;
        border-top: 1px solid #e2e8f0;
    }

    .bank-active {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        cursor: pointer;
    }

    .bank-active input {
        width: 17px;
        height: 17px;
        accent-color: #10254b;
    }

    .bank-btn {
        background: #071d48;
        color: #fff;
        border: none;
        border-radius: 9px;
        padding: 12px 24px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
    }

    .bank-btn:hover {
        background: #183660;
    }

    .bank-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 7px;
        padding: 6px 12px;
        font-size: 12px;
        font-weight: 700;
    }

    .bank-badge-active {
        background: #dcfce7;
        color: #166534;
    }

    .bank-badge-inactive {
        background: #fee2e2;
        color: #991b1b;
    }

    .bank-currency {
        background: #eff6ff;
        color: #1e40af;
    }

    .bank-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .bank-alert {
        padding: 14px 18px;
        border-radius: 10px;
        margin-bottom: 20px;
        font-size: 14px;
        line-height: 1.6;
    }

    .bank-alert-warning {
        background: #fffbeb;
        color: #92400e;
        border: 1px solid #fde68a;
    }

    .bank-alert-success {
        background: #f0fdf4;
        color: #166534;
        border: 1px solid #bbf7d0;
    }

    .bank-alert-error {
        background: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }

    @media (max-width: 768px) {
        .bank-page {
            padding: 14px;
        }

        .bank-card {
            padding: 18px;
        }

        .bank-grid {
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .bank-header h1 {
            font-size: 22px;
        }
    }

    @media (max-width: 480px) {
        .bank-footer {
            flex-direction: column;
            align-items: stretch;
        }

        .bank-btn {
            width: 100%;
        }
    }
</style>

<div class="bank-page">

    <div class="bank-header">
        <h1>Bank Accounts</h1>

        <p>
            Manage bank accounts for USD, EGP and SAR
            bank transfers. Saving an account does not
            credit wallets or confirm bookings.
        </p>
    </div>

    @if(
        !config('bank_topup.enabled')
        || app()->environment('production')
        || config('services.ratehawk.environment') !== 'sandbox'
    )
        <div class="bank-alert bank-alert-warning" role="status">
            Sandbox wallet top-ups are disabled.
            Submission, approval, wallet credit and
            booking resume are unavailable.
        </div>
    @endif

    @if(session('success'))
        <div class="bank-alert bank-alert-success" role="status">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bank-alert bank-alert-error" role="alert">
            <strong>Please review the following errors:</strong>

            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @foreach($banks->concat([null]) as $bank)

        <form
            method="POST"
            action="{{ route(
                'admin.bank-accounts.save',
                $bank?->id ? ['id' => $bank->id] : []
            ) }}"
            class="bank-card"
        >

            @csrf

            <div class="bank-card-header">

                <h2>
                    {{ $bank ? 'Edit Bank Account' : 'Add Bank Account' }}
                </h2>

                @if($bank)
                    <div class="bank-badges">

                        <span class="bank-badge bank-currency">
                            {{ $bank->currency ?? 'USD' }}
                        </span>

                        <span class="bank-badge {{
                            $bank->is_active
                                ? 'bank-badge-active'
                                : 'bank-badge-inactive'
                        }}">
                            {{ $bank->is_active ? 'Active' : 'Inactive' }}
                        </span>

                    </div>
                @endif

            </div>

            <div class="bank-grid">

                <div class="bank-field">
                    <label>Bank Name</label>

                    <input
                        type="text"
                        name="bank_name"
                        placeholder="Enter bank name"
                        value="{{ $bank?->bank_name }}"
                        required
                    >
                </div>

                <div class="bank-field">
                    <label>Account Name</label>

                    <input
                        type="text"
                        name="account_name"
                        placeholder="Enter account holder name"
                        value="{{ $bank?->account_name }}"
                        required
                    >
                </div>

                <div class="bank-field">
                    <label>Account Number</label>

                    <input
                        type="text"
                        name="account_number"
                        placeholder="Enter account number"
                        value="{{ $bank?->account_number }}"
                        required
                    >
                </div>

                <div class="bank-field">
                    <label>IBAN</label>

                    <input
                        type="text"
                        name="iban"
                        placeholder="Enter IBAN"
                        value="{{ $bank?->iban }}"
                        required
                    >
                </div>

                <div class="bank-field">
                    <label>Account Currency</label>

                    <select name="currency" required>

                        <option
                            value="USD"
                            @selected(($bank?->currency ?? 'USD') === 'USD')
                        >
                            USD — US Dollar
                        </option>

                        <option
                            value="EGP"
                            @selected(($bank?->currency ?? 'USD') === 'EGP')
                        >
                            EGP — Egyptian Pound
                        </option>

                        <option
                            value="SAR"
                            @selected(($bank?->currency ?? 'USD') === 'SAR')
                        >
                            SAR — Saudi Riyal
                        </option>

                    </select>
                </div>

            </div>

            <div class="bank-footer">

                <input type="hidden" name="is_active" value="0">

                <label class="bank-active">

                    <input
                        type="checkbox"
                        name="is_active"
                        value="1"
                        @checked($bank?->is_active)
                    >

                    Active bank account

                </label>

                <button type="submit" class="bank-btn">
                    {{ $bank ? 'Save Changes' : 'Add Bank Account' }}
                </button>

            </div>

        </form>

    @endforeach

</div>

@endsection