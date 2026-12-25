const ROLE_LABELS = {
    admin: 'Quản trị viên',
    manager: 'Quản lý',
    cashier: 'Thu ngân',
    warehouse: 'Thủ kho',
    technician: 'Kỹ thuật',
};

const ROLE_SEVERITY = {
    admin: 'contrast',
    manager: 'info',
    cashier: 'success',
    warehouse: 'warn',
};

// Vai trò cửa hàng tự đặt trùng tên với vai trò mặc định thì ghi rõ, kẻo ô chọn có hai dòng giống hệt nhau
const plain = (s) => String(s).trim().toLocaleLowerCase('vi');
const taken = new Set(Object.values(ROLE_LABELS).map(plain));

export const roleLabel = (name) => ROLE_LABELS[name] ?? (taken.has(plain(name)) ? `${name} (tự tạo)` : name);
export const roleSeverity = (name) => ROLE_SEVERITY[name] ?? 'secondary';
