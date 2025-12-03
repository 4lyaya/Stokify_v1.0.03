<?php

namespace App\Notifications;

use App\Models\StockAdjustment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StockAdjustmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public StockAdjustment $adjustment;

    public function __construct(StockAdjustment $adjustment)
    {
        $this->adjustment = $adjustment;
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $adjustment = $this->adjustment;
        $item = $adjustment->item;

        return (new MailMessage)
            ->subject('📊 Notifikasi Penyesuaian Stok')
            ->greeting('Halo ' . $notifiable->name . '!')
            ->line('Penyesuaian stok telah dibuat untuk barang berikut:')
            ->line('')
            ->line('📦 **Detail Barang:**')
            ->line('Kode: ' . $item->code)
            ->line('Nama: ' . $item->name)
            ->line('')
            ->line('📊 **Detail Penyesuaian:**')
            ->line('No. Penyesuaian: ' . $adjustment->adjustment_number)
            ->line('Jenis: ' . $adjustment->type_name)
            ->line('Stok Sebelum: ' . $adjustment->old_quantity)
            ->line('Stok Sesudah: ' . $adjustment->new_quantity)
            ->line('Perubahan: ' . $adjustment->adjustment_with_sign)
            ->line('Alasan: ' . $adjustment->reason_name)
            ->line('Status: ' . $adjustment->status_name)
            ->line('')
            ->action('Lihat Detail Penyesuaian', route('stock-adjustments.show', $adjustment))
            ->line('Terima kasih.');
    }

    public function toArray(object $notifiable): array
    {
        $adjustment = $this->adjustment;

        return [
            'type' => 'stock_adjustment',
            'title' => 'Penyesuaian Stok',
            'message' => 'Penyesuaian stok untuk ' . $adjustment->item->name .
                '. Stok: ' . $adjustment->old_quantity . ' → ' . $adjustment->new_quantity,
            'adjustment_id' => $adjustment->id,
            'adjustment_number' => $adjustment->adjustment_number,
            'item_id' => $adjustment->item_id,
            'item_name' => $adjustment->item->name,
            'old_quantity' => $adjustment->old_quantity,
            'new_quantity' => $adjustment->new_quantity,
            'adjustment' => $adjustment->adjustment,
            'type' => $adjustment->type,
            'reason' => $adjustment->reason,
            'status' => $adjustment->status,
            'url' => route('stock-adjustments.show', $adjustment),
            'icon' => '📊',
            'color' => 'info',
            'timestamp' => now()->toISOString(),
        ];
    }
}
