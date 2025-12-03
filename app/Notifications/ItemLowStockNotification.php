<?php

namespace App\Notifications;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ItemLowStockNotification extends Notification implements ShouldQueue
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
        $minStock = $this->item->min_stock;
        $itemCode = $this->item->code;
        $itemUrl = route('items.show', $this->item);

        return (new MailMessage)
            ->subject('⚠️ Peringatan: Stok Barang Hampir Habis')
            ->greeting('Halo ' . $notifiable->name . '!')
            ->line('Kami ingin memberitahukan bahwa stok barang berikut hampir habis:')
            ->line('')
            ->line('📦 **Detail Barang:**')
            ->line('Kode: ' . $itemCode)
            ->line('Nama: ' . $itemName)
            ->line('Stok Saat Ini: ' . $currentStock . ' ' . $this->item->unit_type_label)
            ->line('Stok Minimal: ' . $minStock . ' ' . $this->item->unit_type_label)
            ->line('Status: **HAMPIR HABIS** ⚠️')
            ->line('')
            ->line('📍 **Lokasi:** ' . ($this->item->location ?? 'Tidak ditentukan'))
            ->line('')
            ->action('Lihat Detail Barang', $itemUrl)
            ->line('Silakan lakukan tindakan yang diperlukan seperti:')
            ->line('• Membuat permintaan pembelian')
            ->line('• Transfer dari gudang lain')
            ->line('• Penyesuaian stok')
            ->line('')
            ->line('Terima kasih telah menggunakan sistem inventaris kami.')
            ->salutation('Salam, Tim Inventaris');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'low_stock',
            'title' => 'Stok Barang Hampir Habis',
            'message' => 'Barang ' . $this->item->name . ' (' . $this->item->code . ') hampir habis. Stok saat ini: ' .
                $this->item->stock_quantity . ', Stok minimal: ' . $this->item->min_stock,
            'item_id' => $this->item->id,
            'item_code' => $this->item->code,
            'item_name' => $this->item->name,
            'current_stock' => $this->item->stock_quantity,
            'min_stock' => $this->item->min_stock,
            'unit_type' => $this->item->unit_type,
            'location' => $this->item->location,
            'url' => route('items.show', $this->item),
            'icon' => '⚠️',
            'color' => 'warning',
            'timestamp' => now()->toISOString(),
        ];
    }

    /**
     * Get the notification's database type.
     */
    public function databaseType(object $notifiable): string
    {
        return 'low-stock';
    }
}
