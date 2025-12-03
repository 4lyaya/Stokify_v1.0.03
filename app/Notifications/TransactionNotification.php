<?php

namespace App\Notifications;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TransactionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $transaction = $this->transaction;

        $mail = (new MailMessage)
            ->subject('💳 Notifikasi Transaksi ' . $transaction->type_label)
            ->greeting('Halo ' . $notifiable->name . '!')
            ->line('Transaksi ' . strtolower($transaction->type_label) . ' telah dibuat:')
            ->line('')
            ->line('📝 **Detail Transaksi:**')
            ->line('No. Transaksi: ' . $transaction->transaction_number);

        if ($transaction->invoice_number) {
            $mail->line('No. Invoice: ' . $transaction->invoice_number);
        }

        $mail->line('Jenis: ' . $transaction->type_label)
            ->line('Tanggal: ' . $transaction->transaction_date->format('d/m/Y'))
            ->line('Total: Rp ' . number_format($transaction->total_amount, 0, ',', '.'))
            ->line('Status: ' . $transaction->status_label)
            ->line('Status Pembayaran: ' . $transaction->payment_status_label);

        if ($transaction->customer) {
            $mail->line('Pelanggan: ' . $transaction->customer->name);
        }

        if ($transaction->supplier) {
            $mail->line('Supplier: ' . $transaction->supplier->name);
        }

        $mail->line('')
            ->action('Lihat Detail Transaksi', route('transactions.show', $transaction))
            ->line('Terima kasih.');

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        $transaction = $this->transaction;

        $data = [
            'type' => 'transaction',
            'title' => 'Transaksi ' . $transaction->type_label,
            'message' => 'Transaksi ' . $transaction->transaction_number . ' telah dibuat',
            'transaction_id' => $transaction->id,
            'transaction_number' => $transaction->transaction_number,
            'transaction_type' => $transaction->type,
            'transaction_date' => $transaction->transaction_date->toISOString(),
            'total_amount' => $transaction->total_amount,
            'status' => $transaction->status,
            'payment_status' => $transaction->payment_status,
            'url' => route('transactions.show', $transaction),
            'timestamp' => now()->toISOString(),
        ];

        // Add icons and colors based on transaction type
        switch ($transaction->type) {
            case Transaction::TYPE_SALE:
                $data['icon'] = '💰';
                $data['color'] = 'success';
                break;
            case Transaction::TYPE_PURCHASE:
                $data['icon'] = '🛒';
                $data['color'] = 'primary';
                break;
            case Transaction::TYPE_TRANSFER:
                $data['icon'] = '🚚';
                $data['color'] = 'info';
                break;
            default:
                $data['icon'] = '📝';
                $data['color'] = 'secondary';
        }

        return $data;
    }
}
