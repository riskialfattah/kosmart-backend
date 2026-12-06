<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit Produk - KosMart</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, sans-serif; }
        body { background: #0f1115; color: white; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: 250px; background: #181b21; border-right: 1px solid #2b3038; padding: 25px 15px; }
        .logo { text-align: center; margin-bottom: 35px; }
        .logo h1 { color: #ff3b30; letter-spacing: 2px; }
        .logo p { color: #777; font-size: 12px; margin-top: 5px; }
        .menu a { display: block; text-decoration: none; color: #c9cdd4; padding: 12px 15px; border-radius: 8px; margin-bottom: 5px; font-size: 14px; }
        .menu a.active { background: #2b1a1a; color: #ff3b30; }
        
        .content { flex: 1; padding: 30px; }
        .topbar h2 { font-size: 25px; margin-bottom: 8px; }
        .description { color: #9ca3af; margin-bottom: 30px; }
        
        .panel { background: #181b21; border: 1px solid #2b3038; border-radius: 12px; padding: 30px; max-width: 600px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #9ca3af; font-size: 14px; }
        .form-control { width: 100%; padding: 12px 15px; border-radius: 8px; background: #0f1115; border: 1px solid #2b3038; color: white; font-size: 14px; }
        .form-control:focus { outline: none; border-color: #ff3b30; }
        textarea.form-control { resize: vertical; min-height: 100px; }
        
        .row { display: flex; gap: 20px; }
        .col { flex: 1; }
        
        .action-buttons { display: flex; gap: 10px; margin-top: 30px; }
        .btn { padding: 12px 20px; border-radius: 8px; text-decoration: none; font-size: 14px; cursor: pointer; border: none; font-weight: bold; text-align: center; }
        .btn-save { background: #ff3b30; color: white; flex: 2; }
        .btn-back { background: #374151; color: white; flex: 1; }
    </style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="logo"><h1>KOSMART</h1><p>ADMIN PANEL</p></div>
        <nav class="menu">
            <a href="/admin/dashboard">🏠 Dashboard</a>
            <a href="/admin/users">👥 Pengguna</a>
            <a href="/admin/products" class="active">📦 Produk</a>
            <a href="/admin/categories">🏷️ Kategori</a>
        </nav>
    </aside>

    <main class="content">
        <div class="topbar">
            <h2>Edit Produk</h2>
            <p class="description">Moderasi atau ubah rincian barang milik mahasiswa.</p>
        </div>

        @if(session('success'))
            <div style="background: #1e3a29; border: 1px solid #10b981; color: #a7f3d0; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; max-width: 600px;">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div style="background: #3b1818; border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; max-width: 600px;">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div style="background: #3b1818; border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; max-width: 600px;">
                <ul style="margin-left: 20px;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="panel">
            <form action="/admin/products/{{ $product->id }}" method="POST">
                @csrf
                @method('PUT')
                
                <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="name" class="form-control" value="{{ $product->name }}" required>
                </div>

                <div class="row">
                    <div class="form-group col">
                        <label>Harga (Rp)</label>
                        <input type="number" name="price" class="form-control" value="{{ $product->price }}" required>
                    </div>
                    <div class="form-group col">
                        <label>Kategori</label>
                        <select name="category_id" class="form-control" required>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ $product->category_id == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="form-group col">
                        <label>Kondisi</label>
                        <select name="condition" class="form-control" required>
                            <option value="baru" {{ $product->condition == 'baru' ? 'selected' : '' }}>Baru</option>
                            <option value="bekas_baik" {{ $product->condition == 'bekas_baik' ? 'selected' : '' }}>Bekas (Sangat Baik)</option>
                            <option value="bekas_layak" {{ $product->condition == 'bekas_layak' ? 'selected' : '' }}>Bekas (Layak Pakai)</option>
                        </select>
                    </div>
                    <div class="form-group col">
                        <label>Status Visibilitas</label>
                        <select name="status" class="form-control" required>
                            <option value="available" {{ $product->status == 'available' ? 'selected' : '' }}>Tersedia (Aktif)</option>
                            <option value="sold" {{ $product->status == 'sold' ? 'selected' : '' }}>Terjual (Sembunyikan)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Lokasi COD</label>
                    <input type="text" name="location" class="form-control" value="{{ $product->location }}">
                </div>

                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="description" class="form-control">{{ $product->description }}</textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-save">💾 Simpan Perubahan Produk</button>
                    <a href="/admin/products" class="btn btn-back">Batal</a>
                </div>
            </form>
        </div>
    </main>
</div>
</body>
</html>
