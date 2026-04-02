import os 
import time
import threading
import queue
import shutil
from datetime import datetime
import subprocess

# ================= CONFIG =================
WATCH_FOLDER = r"D:\Aplikasi Invoice\invoices\proses"
PROCESSED_DIR = r"D:\Aplikasi Invoice\invoices\selesai"
BACKUP_DIR = r"D:\Aplikasi Invoice\backup"
WEB_DIR = r"D:\laragon\www\stok_barang"
MYSQLDUMP = r"D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe"
DBNAME = "stok_barang"
DBUSER = "root"
DBPASS = ""  # kosong jika tidak ada password
POLL_INTERVAL = 2
PRINTER_NAME = "EPSON LX-310 ESC/P (Salin 1)"  # ganti printer nyata
PRINT_DELAY = 2  # delay sebelum print supaya file selesai dibuat
# ==========================================

os.makedirs(WATCH_FOLDER, exist_ok=True)
os.makedirs(PROCESSED_DIR, exist_ok=True)
os.makedirs(BACKUP_DIR, exist_ok=True)

print_queue = queue.Queue()
already_printed_file = os.path.join(BACKUP_DIR, "already_printed.txt")
already_printed = set()
last_backup_day = None

# Load already printed files supaya nggak double print
if os.path.exists(already_printed_file):
    with open(already_printed_file, "r") as f:
        already_printed = set(line.strip() for line in f.readlines())

# ---------------- Printer Worker ----------------
def printer_worker():
    global already_printed
    while True:
        file_path = print_queue.get()
        if file_path is None:
            break
        try:
            lock_file = f"{file_path}.lock"
            
            # Cek jika file sedang diproses oleh thread lain
            if os.path.exists(lock_file):
                print(f"Skipping {file_path}, already in process.")
                continue
            open(lock_file, 'w').close()  # Buat lock file

            time.sleep(PRINT_DELAY)
            
            # Cek keberadaan file sebelum print
            if os.path.exists(file_path):
                print(f"Starting to print: {file_path}")
                result = subprocess.run(f'print /D:"{PRINTER_NAME}" "{file_path}"', shell=True, check=False)
                
                if result.returncode != 0:
                    print(f"Error printing {file_path}, printer not initialized properly.")
                    os.remove(lock_file)  # Hapus lock jika print gagal
                    continue

                print(f"Printed: {file_path}")

                # pindahkan ke folder arsip harian
                today = datetime.now().strftime("%Y-%m-%d")
                dest_dir = os.path.join(PROCESSED_DIR, today)
                os.makedirs(dest_dir, exist_ok=True)
                shutil.move(file_path, os.path.join(dest_dir, os.path.basename(file_path)))
                print(f"Moved to archive: {dest_dir}")

                # tandai sudah diprint (max 2000)
                already_printed.add(os.path.basename(file_path))

                # baca isi lama buat potong kalau lewat 2000
                if os.path.exists(already_printed_file):
                    with open(already_printed_file, "r") as f:
                        lines = [line.strip() for line in f.readlines()]
                else:
                    lines = []

                lines.append(os.path.basename(file_path))
                if len(lines) > 2000:
                    lines = lines[-2000:]
                already_printed = set(lines)

                with open(already_printed_file, "w") as f:
                    f.write("\n".join(lines) + "\n")
            else:
                print(f"File not found before printing: {file_path}")

        except Exception as e:
            print(f"Error printing {file_path}: {e}")
        finally:
            if os.path.exists(lock_file):  # Hapus lock setelah selesai
                os.remove(lock_file)
            print_queue.task_done()
        time.sleep(1)

thread = threading.Thread(target=printer_worker, daemon=True)
thread.start()

# ---------------- Backup Function ----------------
def backup_database_and_web():
    global last_backup_day
    today = datetime.now().date()
    if last_backup_day == today:
        return  # backup sudah dilakukan hari ini

    # Backup database
    db_file = os.path.join(BACKUP_DIR, "db_backup.sql")
    try:
        if DBPASS == "":
            result = subprocess.run([MYSQLDUMP, "-u", DBUSER, DBNAME],
                            capture_output=True, text=True)
        else:
            result = subprocess.run([MYSQLDUMP, "-u", DBUSER, f"-p{DBPASS}", DBNAME],
                            capture_output=True, text=True)

        if result.returncode != 0:
            print("Backup database gagal:")
            print(result.stderr)
        else:
            with open(db_file, "w", encoding="utf-8") as out:
                out.write(result.stdout)
            print("Backup database berhasil:", db_file)

    except Exception as e:
        print(f"Error backing up DB: {e}")

    # Backup web folder
    zip_file = os.path.join(BACKUP_DIR, "web_backup.zip")
    try:
        shutil.make_archive(base_name=zip_file.replace(".zip",""), format="zip", root_dir=WEB_DIR)
        print(f"Web folder backup done: {zip_file}")
    except Exception as e:
        print(f"Error backing up web: {e}")

    last_backup_day = today

# ---------------- Main Loop ----------------
try:
    while True:
        # Backup sekali per hari
        backup_database_and_web()

        # Scan folder untuk file baru
        for root, dirs, files in os.walk(WATCH_FOLDER):
            for f in files:
                if f.endswith(".txt") and f not in already_printed:
                    file_path = os.path.join(root, f)
                    print_queue.put(file_path)
                    print(f"Queued: {file_path}")

        time.sleep(POLL_INTERVAL)
except KeyboardInterrupt:
    print("Exiting...")
    print_queue.put(None)
    thread.join()