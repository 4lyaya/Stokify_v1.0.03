<?php

namespace App\Notifications;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ItemOutOfStockNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The item instance.
     */
    public Item $item;

    /**
     * Create a new notification instance.
     */
    public function __construct(Item $item)
    {
        $this->item = $item;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $itemName = $this->item->name;
        $currentStock = $this->item->stock_quantity;
        $itemCode = $this->item->code;
        $itemUrl = route('items.show', $this->item);
        $lastTransaction = $this->item->histories()->latest()->first();

        $mail = (new MailMessage)
            ->subject('🚨 PERINGATAN: Stok Barang Telah Habis')
            ->greeting('Halo ' . $notifiable->name . '!')
            ->line('Kami ingin memberitahukan bahwa stok barang berikut TELAH HABIS:')
            ->line('')
            ->line('📦 **Detail Barang:**')
            ->line('Kode: ' . $itemCode)
            ->line('Nama: ' . $itemName)
            ->line('Stok Saat Ini: ' . $currentStock . ' ' . $this->item->unit_type_label)
            ->line('Status: **HABIS** 🚨')
            ->line('')
            ->line('📍 **Lokasi:** ' . ($this->item->location ?? 'Tidak ditentukan'));

        if ($lastTransaction) {
            $mail->line('')
                ->line('📅 **Transaksi Terakhir:**')
                ->line('Tanggal: ' . $lastTransaction->created_at->format('d/m/Y H:i'))
                ->line('Jenis: ' . $lastTransaction->type_label)
                ->line('Jumlah: ' . $lastTransaction->quantity_change_with_sign);
        }

        $mail->line('')
            ->action('Lihat Detail Barang', $itemUrl)
            ->line('**TINDAKAN SEGERA DIBUTUHKAN:**')
            ->line('• Buat permintaan pembelian darurat')
            ->line('• Hubungi supplier segera')
            ->line('• Cek ketersediaan di gudang lain')
            ->line('• Update status barang jika perlu')
            ->line('')
            ->line('Terima kasih telah menggunakan sistem inventaris kami.')
            ->salutation('Salam, Tim Inventaris');

        return $mail;
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'out_of_stock',
            'title' => 'Stok Barang Telah Habis',
            'message' => 'Barang ' . $this->item->name . ' (' . $this->item->code . ') telah habis! Stok saat ini: ' .
                $this->item->stock_quantity,
            'item_id' => $this->item->id,
            'item_code' => $this->item->code,
            'item_name' => $this->item->name,
            'current_stock' => $this->item->stock_quantity,
            'unit_type' => $this->item->unit_type,
            'location' => $this->item->location,
            'url' => route('items.show', $this->item),
            'icon' => '🚨',
            'color' => 'danger',
            'timestamp' => now()->toISOString(),
            'urgent' => true,
        ];
    }

    /**
     * Get the notification's database type.
     */
    public function databaseType(object $notifiable): string
    {
        return 'out-of-stock';
    }
}
