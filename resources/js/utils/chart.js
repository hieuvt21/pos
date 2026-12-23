// Thay cho `chart.js/auto` (vite.config.js trỏ về đây): chỉ gói các loại biểu đồ app đang dùng nên file tải nhẹ hơn.
// Thêm loại biểu đồ khác (tròn, radar...) thì đăng ký thêm phần của nó ở đây.
import { BarController, BarElement, CategoryScale, Chart, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip);

export default Chart;
